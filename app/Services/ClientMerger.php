<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A new connection is booked as a "Pending" client without a customer ID. When the ISP's ID
 * turns out to belong to a client we already have (e.g. imported from the ISP list) and the
 * phone number is the same, it is the same person: the pending record is merged into the
 * existing client instead of refusing the ID (the (isp_code, username) key allows one row).
 */
class ClientMerger
{
    /** Every table whose rows point at a client. */
    private const CLIENT_TABLES = [
        'tickets', 'inventory_movements', 'client_comments', 'due_bills', 'due_bill_payments', 'bill_followups',
        'client_wallet_transactions', 'sms_logs', 'payment_claims', 'ticket_ratings',
    ];

    /** Fields copied from the pending record when the existing client has none. */
    private const FILL_EMPTY = ['contact', 'secondary_contact', 'email', 'address', 'package', 'gps_location', 'Onu_mac', 'onu_serial', 'onu_brand'];

    /** The other client that already has this customer ID in the same ISP, if any. */
    public function owner(Client $client, string $customerId): ?Client
    {
        return Client::where('isp_code', $client->isp_code)
            ->where('username', $customerId)
            ->where('id', '!=', $client->id)
            ->first();
    }

    /** Same phone number (01XXXXXXXXX, +8801…, spaces and dashes ignored), on either number. */
    public function samePhone(Client $a, Client $b): bool
    {
        $na = array_filter([static::phoneKey($a->contact), static::phoneKey($a->secondary_contact)]);
        $nb = array_filter([static::phoneKey($b->contact), static::phoneKey($b->secondary_contact)]);

        return (bool) array_intersect($na, $nb);
    }

    /** The pending client may be merged into $owner. */
    public function canMerge(Client $pending, Client $owner): bool
    {
        return $pending->isPending() && !$pending->is($owner) && $this->samePhone($pending, $owner);
    }

    /**
     * Move everything of $pending to $owner, fill the owner's empty fields, and remove the
     * pending record. Returns the owner, fresh.
     */
    public function merge(Client $pending, Client $owner): Client
    {
        return DB::transaction(function () use ($pending, $owner) {
            foreach (self::CLIENT_TABLES as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'client_id')) {
                    DB::table($table)->where('client_id', $pending->id)->update(['client_id' => $owner->id]);
                }
            }

            $fill = [];
            foreach (self::FILL_EMPTY as $field) {
                if (trim((string) $owner->{$field}) === '' && trim((string) $pending->{$field}) !== '') {
                    $fill[$field] = $pending->{$field};
                }
            }
            $note = 'New connection #' . $pending->id . ' (' . now()->format('d M Y') . ') merged here: same customer ID and phone.';
            $fill['comment'] = trim(trim((string) $owner->comment) . "\n" . $note);
            $owner->forceFill($fill)->save();

            $pending->forceFill([
                'comment' => trim(trim((string) $pending->comment) . "\nMerged into client #{$owner->id} ({$owner->username})."),
            ])->save();
            $pending->delete();

            return $owner->fresh();
        });
    }

    /** Last 10 digits of a Bangladesh mobile number, or null. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }
}
