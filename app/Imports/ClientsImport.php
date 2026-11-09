<?php

namespace App\Imports;

use App\Models\Client;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Maatwebsite\Excel\Concerns\Importable;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class ClientsImport implements ToCollection, WithHeadingRow, WithProgressBar
{
    use Importable;

    protected string $isp_code;

    protected array $ispConfig = [

        // Headers: Carnival_ID, Name, Address, Mobile, Email, Package, Package_Price,
        //          Expiration, Status, Balance, Account_Status, Client_Type, Area
        'carnival' => [
            'heading_row'     => 1,
            'username_keys'   => ['carnival_id', 'username', 'customer_id', 'customerid', 'cust_id', 'client_id', 'clientid', 'clients_id', 'clientsid', 'id'],
            'contact_keys'    => ['mobile', 'mobile_no', 'mobile_number', 'phone', 'phone_number', 'contact'],
            'expiration_keys' => ['expiration', 'exp_date', 'expiration_date', 'expire_date', 'expiry', 'expiry_date', 'expiry_date_time', 'validity', 'validity_date', 'valid_until', 'valid_till', 'valid_to', 'exp_time'],
            'status_key'      => 'status',
            'name_key'        => 'name',
            'email_key'       => 'email',
            'package_key'     => 'package',
            'area_key'        => 'area',
            'address_key'     => 'address',
        ],

        // Headers: SL, Client ID, Login ID, Client Name, Area, Mobile Number, Package,
        //          Package Price, Balance, Connection Status, Subscription Status,
        //          Expired Date, Address
        'bijoy' => [
            'heading_row'     => 1,
            'username_keys'   => ['login_id', 'username'],
            'contact_keys'    => ['mobile_number', 'mobile', 'mobile_no', 'phone', 'phone_number', 'contact'],
            'expiration_keys' => ['expired_date', 'exp_date', 'expiration', 'expiration_date', 'expire_date', 'expiry', 'expiry_date', 'validity', 'valid_until', 'valid_till', 'valid_to'],
            'status_key'      => 'subscription_status',
            'name_key'        => 'client_name',
            'email_key'       => 'email',
            'package_key'     => 'package',
            'area_key'        => 'area',
            'address_key'     => 'address',
        ],

        'icc' => [
            'heading_row'     => 2,
            'username_keys'   => ['username', 'customer_id', 'customerid', 'cust_id', 'client_id', 'clientid', 'clients_id', 'clientsid', 'id', 'carnival_id'],
            'contact_keys'    => ['mobile', 'mobile_no', 'mobile_number', 'phone', 'phone_number', 'contact'],
            'expiration_keys' => ['exp_date', 'expiration', 'expiration_date', 'expire_date', 'expiry', 'expiry_date', 'expiry_date_time', 'validity', 'validity_date', 'valid_until', 'valid_till', 'valid_to', 'exp_time'],
            'status_key'      => 'status',
            'name_key'        => 'name',
            'email_key'       => 'email',
            'package_key'     => 'package',
            'area_key'        => 'area',
            'address_key'     => null,
        ],
    ];

    public function __construct(string $isp_code)
    {
        $this->isp_code = strtolower(trim($isp_code));
    }

    public function headingRow(): int
    {
        return $this->ispConfig[$this->isp_code]['heading_row'] ?? 1;
    }

    public function collection(Collection $rows)
    {
        $config = $this->ispConfig[$this->isp_code] ?? null;

        if (!$config) {
            Session::push('import_errors', "Unknown ISP code: {$this->isp_code}");
            return;
        }

        // A file this importer cannot read must say so. Quietly "importing" zero rows (what an
        // unfamiliar layout used to do) looks exactly like an import that does not work.
        $this->assertLayoutMatches($rows, $config);

        // One query per 400 usernames instead of one per row: the database is often a remote server.
        $existingByUsername = $this->loadExistingClients($rows, $config);

        // All or nothing for the file as a whole, and one commit instead of one per row.
        DB::transaction(function () use ($rows, $config, &$existingByUsername) {
            $ignoredRows = [];

            foreach ($rows as $index => $row) {

                // 1. Username resolve — skip if empty
                $username = $this->usernameOf($row, $config);
                if ($username === null) {
                    if ($this->rowHasData($row)) {
                        $ignoredRows[] = $this->headingRow() + 1 + $index;
                    }
                    continue;
                }

                // 2. Expiration
                $rawExpiration = $this->resolveExpiration($row, $config['expiration_keys']);
                $expiration = $this->parseExpiration($rawExpiration);

                if (empty($expiration) && !empty($rawExpiration)) {
                    \Log::warning("[{$this->isp_code}] Failed to parse expiration for {$username}: " . (is_scalar($rawExpiration) ? $rawExpiration : json_encode($rawExpiration)));
                }

                // 3. Status
                // NOTE: 'connection_status' (Online/Offline) ইচ্ছা করেই fallback থেকে বাদ —
                // এটা subscription status না, তাই Offline ভুল করে Active হয়ে যেত।
                $rawStatus = (string) $this->resolveField($row, [
                    $config['status_key'], 'client_status', 'account_status',
                ]);
                $status = $this->normalizeStatus($rawStatus);

                // 4. Address
                $address = $this->resolveAddress($row, $config);

                // 5. New values — isp_code INCLUDED so it updates on change
                $newValues = $this->onlyPresentValues([
                    'isp_code'   => $this->isp_code,  // ← last imported ISP জিতবে
                    'name'       => $this->resolveField($row, [$config['name_key'], 'client_name', 'customer_name', 'full_name']),
                    'contact'    => $this->normalizeMobile($this->resolveField($row, $config['contact_keys'])),
                    'secondary_contact' => $this->normalizeMobile($this->resolveField($row, ['secondary_contact', 'alternate_contact', 'alternate_mobile'])),
                    'email'      => $this->resolveField($row, [$config['email_key'], 'email_address']),
                    'address'    => $address,
                    'package'    => $this->resolvePackage($row, $config),
                    'password'   => $this->resolveField($row, ['password', 'pppoe_password']),
                    'Onu_mac'    => $this->resolveField($row, ['onu_mac', 'onu_mac_address', 'mac_address']),
                    'onu_serial' => $this->resolveField($row, ['onu_serial', 'onu_serial_number']),
                    'onu_brand'  => $this->resolveField($row, ['onu_brand']),
                    'cable'      => $this->resolveField($row, ['cable', 'cable_meter', 'cable_length']),
                    'billing_type' => $this->resolveField($row, ['billing_type']),
                    'gps_location' => $this->resolveField($row, ['gps_location', 'location']),
                    'comment'    => $this->resolveField($row, ['comment', 'remarks', 'note']),
                    'expiration' => $expiration,
                    'status'     => trim($rawStatus) === '' ? null : $status,
                ]);

                try {
                    // 6. A username is one client, whichever ISP file it was first imported from.
                    // Prefer the client that already belongs to the ISP being imported, then one of
                    // another ISP (it is moved here), then a deleted one (it is restored).
                    $existing = $this->pickExisting($existingByUsername[$this->usernameKey($username)] ?? []);

                    // শিটে আছে মানে ক্লায়েন্ট এখনো ISP-তে আছে — ডিলিট করা থাকলে restore করো
                    if ($existing && $existing->trashed()) {
                        $existing->restore();

                        Session::push('import_changes', [
                            'isp_code'     => $this->isp_code,
                            'old_isp_code' => $existing->isp_code,
                            'username'     => $username,
                            'field'        => 'deleted_at',
                            'old'          => 'deleted',
                            'new'          => 'restored',
                        ]);
                    }

                    if ($existing) {
                        // A blank or unparsable cell must never destroy stored data.
                        if ($rawExpiration !== null && $rawExpiration !== '' && $expiration === null) {
                            unset($newValues['expiration']);
                            \Log::info("[{$this->isp_code}] Kept existing expiration for {$username}: " . $existing->expiration);
                        }

                        // 7. কী কী চেঞ্জ হয়েছে detect করো
                        $changes = $this->detectChanges($existing, $newValues);

                        if (!empty($changes)) {
                            $previousIspCode = $existing->isp_code;
                            $existing->update($newValues);

                            foreach ($changes as $field => $change) {
                                Session::push('import_changes', [
                                    'isp_code'     => $this->isp_code,
                                    'old_isp_code' => $previousIspCode,
                                    'username'     => $username,
                                    'field'        => $field,
                                    'old'          => $change['old'],
                                    'new'          => $change['new'],
                                ]);
                            }
                        } else {
                            Session::push('import_skipped',
                                "[{$this->isp_code}] {$username}: no changes detected"
                            );
                        }

                    } else {
                        // 8. নতুন client
                        $created = Client::create(array_merge([
                            'isp_code' => $this->isp_code,
                            'username' => $username,
                            'name'     => $newValues['name'] ?? $username,
                            'status'   => $newValues['status'] ?? 'Active',
                        ], $newValues));

                        // the same username twice in one file updates the client created a moment ago
                        $existingByUsername[$this->usernameKey($username)][] = $created;

                        Session::push('import_new', [
                            'isp_code' => $this->isp_code,
                            'username' => $username,
                        ]);
                    }

                } catch (\Exception $e) {
                    Session::push('import_errors',
                        "[{$this->isp_code}] {$username}: " . $e->getMessage()
                    );
                }
            }

            if ($ignoredRows) {
                Session::push('import_errors', sprintf(
                    'Sheet row(s) %s%s had other data but no client ID, so they were not imported.',
                    implode(', ', array_slice($ignoredRows, 0, 8)),
                    count($ignoredRows) > 8 ? ' … (' . count($ignoredRows) . ' rows)' : ''
                ));
            }
        });
    }

    // ── File layout and lookups ───────────────────────────────────────────────

    /**
     * The file must have the column that holds the client ID for the selected ISP.
     * Without it every row would be skipped without a word.
     */
    protected function assertLayoutMatches(Collection $rows, array $config): void
    {
        $isp = ucfirst($this->isp_code);

        if ($rows->isEmpty()) {
            throw new \RuntimeException("The file has no client rows after heading row {$this->headingRow()}.");
        }

        $headings = collect($rows->first())->keys()->map(function ($key) {
            return (string) $key;
        })->all();

        foreach ($config['username_keys'] as $key) {
            if (in_array($key, $headings, true)) {
                return;
            }
        }

        $label = function (string $key) {
            return preg_replace('/\bId\b/', 'ID', ucwords(str_replace('_', ' ', $key)));
        };

        $expected = collect($config['username_keys'])->take(2)->map($label)->implode(' or ');
        $found = collect($headings)
            ->reject(function ($h) {
                return $h === '' || is_numeric($h);
            })
            ->map($label)
            ->take(14)
            ->implode(', ');

        $hint = '';
        if ($this->isp_code !== 'bijoy' && in_array('login_id', $headings, true)) {
            $hint = ' This looks like a Bijoy file: choose Bijoy.';
        } elseif ($this->isp_code !== 'carnival' && in_array('carnival_id', $headings, true)) {
            $hint = ' This looks like a Carnival file: choose Carnival.';
        }

        throw new \RuntimeException(
            "No \"{$expected}\" column was found for {$isp}, so nothing was imported."
            . ($found !== '' ? " Columns in the file: {$found}." : ' No column headings were found in the heading row.')
            . $hint
            . " Check the ISP you selected and that the column headings are on row {$this->headingRow()}."
        );
    }

    /** The client ID of a row, or null when the row has none. */
    protected function usernameOf($row, array $config): ?string
    {
        $username = $this->resolveField($row, $config['username_keys']);

        if ($username === null || is_array($username)) {
            return null;
        }

        $username = trim((string) $username);

        return $username === '' ? null : $username;
    }

    /** True when any cell of the row holds something (blank rows at the end of a sheet do not). */
    protected function rowHasData($row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && is_scalar($value) && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    /** Case and trailing spaces do not matter to the database, so they must not matter here. */
    protected function usernameKey(string $username): string
    {
        return mb_strtolower(trim($username));
    }

    /**
     * Every client (deleted ones too) whose username appears in the file,
     * grouped by username. A username may exist more than once (once per ISP).
     */
    protected function loadExistingClients(Collection $rows, array $config): array
    {
        $usernames = [];

        foreach ($rows as $row) {
            $username = $this->usernameOf($row, $config);
            if ($username !== null) {
                $usernames[$username] = true;
            }
        }

        $byUsername = [];

        foreach (array_chunk(array_keys($usernames), 400) as $chunk) {
            Client::withTrashed()->whereIn('username', $chunk)->get()->each(function (Client $client) use (&$byUsername) {
                $byUsername[$this->usernameKey((string) $client->username)][] = $client;
            });
        }

        return $byUsername;
    }

    /** Same ISP first, then another ISP; live clients before deleted ones. */
    protected function pickExisting(array $candidates): ?Client
    {
        if (!$candidates) {
            return null;
        }

        usort($candidates, function (Client $a, Client $b) {
            $rank = function (Client $c) {
                return ($c->isp_code === $this->isp_code ? 0 : 2) + ($c->trashed() ? 1 : 0);
            };

            return [$rank($a), $a->id] <=> [$rank($b), $b->id];
        });

        return $candidates[0];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Changed fields detect করো।
     * isp_code change হলে সেটাও ধরবে।
     */
    protected function detectChanges(Client $existing, array $newValues): array
    {
        $changes = [];

        foreach ($newValues as $field => $newValue) {

            $oldValue = $existing->{$field};

            // Expiration — date only compare
            if ($field === 'expiration') {
                $oldNorm = $oldValue ? Carbon::parse($oldValue)->format('Y-m-d') : null;
                $newNorm = $newValue ? Carbon::parse($newValue)->format('Y-m-d') : null;

                if ($oldNorm !== $newNorm) {
                    $changes[$field] = ['old' => $oldNorm, 'new' => $newNorm];
                }
                continue;
            }

            // বাকি সব — trimmed string compare
            $oldNorm = trim((string)($oldValue ?? ''));
            $newNorm = trim((string)($newValue ?? ''));

            if ($oldNorm !== $newNorm) {
                $changes[$field] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        return $changes;
    }

    protected function resolveField($row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if ($key === null) continue;
            $val = $row[$key] ?? null;
            if ($val !== null && $val !== '') return $val;
        }
        return null;
    }

    /**
     * HeadingRow normalises "Expiry Date" to "expiry_date". The fallback
     * also supports provider-specific labels such as "Valid Till".
     */
    protected function resolveExpiration($row, array $keys): mixed
    {
        $value = $this->resolveField($row, $keys);

        if ($value !== null && $value !== '') {
            return $value;
        }

        foreach ($row as $heading => $candidate) {
            $heading = strtolower((string) $heading);

            if (preg_match('/(?:expiration|expiry|expire|validity|valid_until|valid_till|valid_to)/', $heading)
                && $candidate !== null && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Package resolve। Carnival-এর Expired ক্লায়েন্টদের package "Default service"
     * (price 999999) আসে — এটা আসল package না, তাই বাদ দিই যাতে আগের package মুছে না যায়।
     */
    protected function resolvePackage($row, array $config): mixed
    {
        $package = $this->resolveField($row, [
            $config['package_key'], 'package_name', 'service_package', 'plan',
        ]);

        if (is_string($package) && strtolower(trim($package)) === 'default service') {
            return null;
        }

        return $package;
    }

    /**
     * মোবাইল নম্বর normalize: Excel-এ শুরুর 0 হারিয়ে গেলে ফেরত আনে,
     * আর +880 / 880 prefix 0 দিয়ে বদলায়।
     */
    protected function normalizeMobile(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;

        // 1.78365E+9 ধরনের float হলে
        if (is_float($value)) {
            $value = number_format($value, 0, '', '');
        }

        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '') return null;

        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            $digits = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0' . $digits;
        }

        return $digits;
    }

    /**
     * Blank cell যেন saved data মুছে না ফেলে। String মান trim করা হয়
     * (যেমন Carnival-এর "Md. Asif " নামের শেষের স্পেস)।
     */
    protected function onlyPresentValues(array $values): array
    {
        $values = array_map(static function ($value) {
            return is_string($value) ? trim($value) : $value;
        }, $values);

        return array_filter($values, static function ($value) {
            return $value !== null && $value !== '';
        });
    }

    protected function resolveAddress($row, array $config): ?string
    {
        if (!empty($config['address_key'])) {
            $address = $this->resolveField($row, [
                $config['address_key'], 'full_address', 'client_address', 'customer_address',
            ]);

            return $address !== null ? (string) $address : null;
        }

        $parts = array_filter([
            $row['flat_level'] ?? null,
            $row['house']      ?? null,
            $row['road']       ?? null,
            $row[$config['area_key']] ?? null,
        ]);

        return !empty($parts) ? implode(', ', $parts) : null;
    }

    protected function parseExpiration(mixed $value): ?\DateTime
    {
        if (empty($value)) return null;

        // Trim whitespace
        $value = is_string($value) ? trim($value) : $value;
        if (empty($value) || in_array(strtolower((string)$value), ['-', 'n/a', 'null', '0000-00-00', '0000-00-00 00:00:00'])) {
            return null;
        }

        try {
            // Laravel Excel may already hydrate the date as a DateTime object.
            if ($value instanceof \DateTimeInterface) {
                return Carbon::instance($value);
            }

            if (is_numeric($value)) {
                // Excel numeric date format
                return Date::excelToDateTimeObject($value);
            } elseif (is_string($value)) {
                // Bijoy/ICC may repeat the ISO date in one cell, e.g.
                // "2026-11-02 2026-11-02". First ISO date is authoritative.
                if (in_array($this->isp_code, ['bijoy', 'icc'], true)
                    && preg_match('/^\s*(\d{4}[-\/.]\d{1,2}[-\/.]\d{1,2})/', $value, $matches)) {
                    $value = $matches[1];
                }

                // Normalize dots/slashes to hyphens for standard format checking
                $normalized = str_replace(['/', '.'], '-', $value);
                $parsed = null;

                // Carnival exports month/day/year (11/27/2025 6:00), while Bijoy and ICC
                // export ISO or "25 Nov 2026". Carnival formats are tried first so
                // 11/12/2025 is read as 12 November, not 11 December.
                $formats = $this->isp_code === 'carnival' ? [
                    'm/d/Y G:i',
                    'm/d/Y H:i',
                    'm/d/Y g:i A',
                    'm-d-Y G:i',
                    'm-d-Y H:i',
                    'm-d-Y g:i A',
                    'm/d/Y',
                    'm-d-Y',
                ] : [];

                $formats = array_merge($formats, [
                    // Bijoy: "25 Nov 2026"
                    'd M Y',
                    'd M Y H:i',
                    'd M Y h:i A',
                    'd M Y H:i:s',
                    'Y-m-d H:i:s',
                    'Y-m-d H:i',
                    'Y-m-d',
                    'd-m-Y',
                    'm-d-Y',
                    'd-m-Y H:i:s',
                    'm-d-Y H:i:s',
                    'd/m/Y',
                    'm/d/Y',
                    'Y/m/d',
                ]);

                foreach ([$value, $normalized] as $valToTest) {
                    foreach ($formats as $format) {
                        try {
                            $parsed = \DateTime::createFromFormat($format, $valToTest);
                            if ($parsed && $parsed->format('Y') > 1970) break 2;
                        } catch (\Exception) {
                            continue;
                        }
                    }
                }

                // Fallback to Carbon::parse if specific formats didn't work
                if (!$parsed || $parsed->format('Y') <= 1970) {
                    $parsed = Carbon::parse($value);
                }

                return $parsed instanceof \DateTime ? $parsed : $parsed->toDateTime();
            }
        } catch (\Exception $e) {
            \Log::warning("Failed to parse expiration date: " . (is_scalar($value) ? $value : json_encode($value)) . " - " . $e->getMessage());
            return null;
        }

        return null;
    }

    protected function normalizeStatus(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'active', 'registered', 'enabled', 'paid'          => 'Active',
            'expired', 'inactive', 'unpaid',
            'renewal failed', 'renewal_failed'                 => 'Expired',
            'suspended', 'blocked', 'disabled', 'disable'      => 'Suspended',
            default                                            => 'Active',
        };
    }
}
