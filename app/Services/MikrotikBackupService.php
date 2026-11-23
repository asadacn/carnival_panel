<?php

namespace App\Services;

use App\Models\IspSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Daily MikroTik config backup kept on the panel PC.
 *
 * The panel logs in over SSH with its own key (the panel's read-only router user, key imported once)
 * and saves the output of "/export" as a dated .rsc file. No file is written on the router, no FTP.
 * Runs once a day by itself (started in the background from a router check-in), or with "Back up now".
 * The export contains the router's secrets (PPPoE password, ...): the files are only downloadable by
 * logged-in panel users.
 */
class MikrotikBackupService
{
    const KEY_LAST_OK = 'mikrotik_backup_last_ok';
    const KEY_LAST_ERROR = 'mikrotik_backup_last_error';
    const KEY_LAST_TRY = 'mikrotik_backup_last_try';
    const KEY_SSH_PORT = 'mikrotik_ssh_port';
    const KEEP = 60;

    /** @var callable|null test hook: fn (array $command) => [exitCode, stdout, stderr] */
    public $runner;

    /** @var string|null test hook: folder instead of storage/app/mikrotik */
    public $baseDir;

    private $usage;

    public function __construct(MikrotikUsageService $usage)
    {
        $this->usage = $usage;
    }

    public function dir(): string
    {
        return $this->base() . DIRECTORY_SEPARATOR . 'backups';
    }

    private function keyPath(): string
    {
        return $this->base() . DIRECTORY_SEPARATOR . 'panel_backup_key';
    }

    private function base(): string
    {
        return $this->baseDir ?: storage_path('app' . DIRECTORY_SEPARATOR . 'mikrotik');
    }

    public function sshPort(): int
    {
        return (int) IspSetting::get(self::KEY_SSH_PORT, 22) ?: 22;
    }

    public function sshBinary(): string
    {
        $windows = 'C:\\Windows\\System32\\OpenSSH\\ssh.exe';

        return is_file($windows) ? $windows : 'ssh';
    }

    private function keygenBinary(): string
    {
        $windows = 'C:\\Windows\\System32\\OpenSSH\\ssh-keygen.exe';

        return is_file($windows) ? $windows : 'ssh-keygen';
    }

    /** The panel's public key (made on first use). */
    public function publicKey(): string
    {
        $this->ensureKey();

        return trim((string) file_get_contents($this->keyPath() . '.pub'));
    }

    public function ensureKey(): void
    {
        $key = $this->keyPath();
        if (is_file($key) && is_file($key . '.pub')) {
            return;
        }
        if (!is_dir(dirname($key))) {
            mkdir(dirname($key), 0700, true);
        }
        @unlink($key);
        @unlink($key . '.pub');

        // RSA: RouterOS 6 only imports RSA / DSA keys
        [$code, , $err] = $this->run([$this->keygenBinary(), '-q', '-t', 'rsa', '-b', '2048', '-N', '', '-C', 'carnival-panel-backup', '-f', $key]);
        if ($code !== 0 || !is_file($key . '.pub')) {
            throw new RuntimeException('Could not make the backup key: ' . trim($err));
        }

        // Windows OpenSSH refuses a private key other users can read
        if (DIRECTORY_SEPARATOR === '\\') {
            $user = getenv('USERNAME') ?: get_current_user();
            $this->run(['icacls', $key, '/inheritance:r', '/grant:r', $user . ':F']);
        }
    }

    /** Due when the last good backup is older than 20 hours (and nothing was tried in the last hour). */
    public function due(?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();
        if (!$this->usage->apiConfigured()) {
            return false;
        }
        $lastTry = IspSetting::get(self::KEY_LAST_TRY);
        if ($lastTry && Carbon::parse($lastTry)->greaterThan($now->copy()->subHour())) {
            return false;
        }
        $lastOk = IspSetting::get(self::KEY_LAST_OK);

        return !$lastOk || Carbon::parse($lastOk)->lessThan($now->copy()->subHours(20));
    }

    /**
     * Take a backup now. Returns the saved file name; throws with a readable message on failure
     * (also kept for the dashboard).
     */
    public function backup(?Carbon $now = null): string
    {
        $now = $now ?: Carbon::now();
        IspSetting::set(self::KEY_LAST_TRY, $now->toDateTimeString());

        try {
            $settings = $this->usage->apiSettings();
            if ($settings['host'] === '' || $settings['user'] === '') {
                throw new RuntimeException('Set up the MikroTik API login first (MikroTik page).');
            }
            $this->ensureKey();

            if (!is_dir($this->dir())) {
                mkdir($this->dir(), 0700, true);
            }

            [$code, $out, $err] = $this->run([
                $this->sshBinary(),
                '-i', $this->keyPath(),
                '-p', (string) $this->sshPort(),
                '-o', 'BatchMode=yes',
                '-o', 'ConnectTimeout=8',
                // RouterOS 6 (strong-crypto off) offers only hmac-sha1 / hmac-md5 and ssh-rsa, which new OpenSSH turns off
                '-o', 'MACs=+hmac-sha1',
                '-o', 'HostKeyAlgorithms=+ssh-rsa',
                '-o', 'PubkeyAcceptedAlgorithms=+ssh-rsa',
                '-o', 'StrictHostKeyChecking=accept-new',
                '-o', 'UserKnownHostsFile=' . $this->base() . DIRECTORY_SEPARATOR . 'known_hosts',
                $settings['user'] . '@' . $settings['host'],
                '/export',
            ], 90);

            if ($code !== 0) {
                throw new RuntimeException($this->explainSshError(trim($err) ?: trim($out), $code));
            }
            $out = str_replace("\r\n", "\n", $out);
            if (strpos($out, '/interface') === false && strpos($out, '/ip ') === false) {
                throw new RuntimeException('The router answered, but not with a config export.');
            }

            $name = $now->format('Y-m-d_His') . '.rsc';
            file_put_contents($this->dir() . DIRECTORY_SEPARATOR . $name, $out);
            $this->prune();

            IspSetting::set(self::KEY_LAST_OK, $now->toDateTimeString());
            IspSetting::set(self::KEY_LAST_ERROR, '');

            return $name;
        } catch (RuntimeException $e) {
            IspSetting::set(self::KEY_LAST_ERROR, $now->format('d M Y, h:i A') . ': ' . $e->getMessage());
            throw $e;
        }
    }

    /** Backup in a background PHP process, so the request that noticed it is due is not slowed down. */
    public function startInBackground(): bool
    {
        if (app()->runningUnitTests() || !Cache::add('mikrotik_backup_starting', 1, 600)) {
            return false;
        }
        $php = $this->phpBinary();
        $artisan = base_path('artisan');
        if (DIRECTORY_SEPARATOR === '\\') {
            pclose(popen('start "" /B "' . $php . '" "' . $artisan . '" mikrotik:backup > NUL 2>&1', 'r'));
        } else {
            exec(escapeshellarg($php) . ' ' . escapeshellarg($artisan) . ' mikrotik:backup > /dev/null 2>&1 &');
        }

        return true;
    }

    private function phpBinary(): string
    {
        if (PHP_BINARY && preg_match('/php(-cgi)?(\.exe)?$/i', PHP_BINARY)) {
            return preg_replace('/-cgi(\.exe)?$/i', '$1', PHP_BINARY);
        }
        $ini = php_ini_loaded_file();
        if ($ini) {
            foreach (['php.exe', 'php'] as $bin) {
                if (is_file(dirname($ini) . DIRECTORY_SEPARATOR . $bin)) {
                    return dirname($ini) . DIRECTORY_SEPARATOR . $bin;
                }
            }
        }

        return 'php';
    }

    /** Saved backups, newest first: [name, size, at, changed (vs the one before)]. */
    public function list(): array
    {
        $files = glob($this->dir() . DIRECTORY_SEPARATOR . '*.rsc') ?: [];
        rsort($files, SORT_STRING);

        $out = [];
        foreach ($files as $i => $file) {
            $next = $files[$i + 1] ?? null;
            $out[] = [
                'name'    => basename($file),
                'size'    => filesize($file),
                'at'      => Carbon::createFromFormat('Y-m-d_His', basename($file, '.rsc')),
                'changed' => $next ? $this->body($file) !== $this->body($next) : null,
            ];
        }

        return $out;
    }

    /** Full path of a saved backup, or null (only our own file names are accepted). */
    public function path(string $name): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}\.rsc$/', $name)) {
            return null;
        }
        $path = $this->dir() . DIRECTORY_SEPARATOR . $name;

        return is_file($path) ? $path : null;
    }

    public function lastOk(): ?Carbon
    {
        $v = IspSetting::get(self::KEY_LAST_OK);

        return $v ? Carbon::parse($v) : null;
    }

    public function lastError(): ?string
    {
        return IspSetting::get(self::KEY_LAST_ERROR) ?: null;
    }

    /** Export text without its first comment line (date / time), to tell real changes. */
    private function body(string $file): string
    {
        $text = (string) file_get_contents($file);

        return preg_replace('/^#[^\n]*\n/', '', $text, 1);
    }

    private function prune(): void
    {
        $files = glob($this->dir() . DIRECTORY_SEPARATOR . '*.rsc') ?: [];
        rsort($files, SORT_STRING);
        foreach (array_slice($files, self::KEEP) as $old) {
            @unlink($old);
        }
    }

    private function explainSshError(string $err, int $code = 255): string
    {
        if ($err === '') {
            return 'Could not reach SSH on the router (ssh exit code ' . $code . ', no message): paste the backup setup commands into the router once (Router dashboard > Backups).';
        }
        if (stripos($err, 'Permission denied') !== false) {
            return 'The router refused the panel\'s key: paste the backup setup commands (Router dashboard > Backups) into the router once.';
        }
        if (stripos($err, 'Unable to negotiate') !== false) {
            return 'This PC and the router share no SSH encryption method (' . $err . '). On the router run: /ip ssh set strong-crypto=yes';
        }
        if (stripos($err, 'Connection refused') !== false || stripos($err, 'timed out') !== false) {
            return 'SSH on the router is off or not open for this PC: paste the backup setup commands into the router once.';
        }

        return 'SSH to the router failed: ' . $err;
    }

    /**
     * Environment for ssh / ssh-keygen. Under the web server PHP runs as FastCGI with almost no
     * environment (no USERPROFILE, no ProgramData), and Windows OpenSSH then quits at once with
     * exit code 255 and no message. Fill in what is missing; null = inherit as is (not Windows).
     */
    private function childEnv(): ?array
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return null;
        }

        $env = getenv() ?: [];
        $has = array_change_key_case($env, CASE_UPPER);
        $user = getenv('USERNAME') ?: get_current_user();
        $profile = getenv('USERPROFILE') ?: 'C:\\Users\\' . $user;
        if (!is_dir($profile)) {
            $profile = $this->base();
        }
        $defaults = [
            'SystemRoot'      => 'C:\\WINDOWS',
            'SystemDrive'     => 'C:',
            'windir'          => 'C:\\WINDOWS',
            'ProgramData'     => 'C:\\ProgramData',
            'ALLUSERSPROFILE' => 'C:\\ProgramData',
            'USERNAME'        => $user,
            'USERPROFILE'     => $profile,
            'HOMEDRIVE'       => substr($profile, 0, 2),
            'HOMEPATH'        => substr($profile, 2),
            'APPDATA'         => $profile . '\\AppData\\Roaming',
            'LOCALAPPDATA'    => $profile . '\\AppData\\Local',
            'TEMP'            => sys_get_temp_dir(),
            'TMP'             => sys_get_temp_dir(),
        ];
        foreach ($defaults as $key => $value) {
            if (!isset($has[strtoupper($key)])) {
                $env[$key] = $value;
            }
        }

        return $env;
    }

    /** Run a program without a shell; returns [exit code, stdout, stderr]. */
    private function run(array $command, int $timeout = 30): array
    {
        if ($this->runner) {
            return ($this->runner)($command);
        }

        $proc = proc_open($command, [0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, null, $this->childEnv(), ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            throw new RuntimeException('Could not start ' . basename($command[0]) . '.');
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $out = '';
        $err = '';
        $start = time();
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $out .= (string) stream_get_contents($pipes[1]);
                $err .= (string) stream_get_contents($pipes[2]);
                break;
            }
            if (time() - $start > $timeout) {
                proc_terminate($proc);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                throw new RuntimeException('The router did not answer in time.');
            }
            usleep(100000);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        return [(int) $status['exitcode'], $out, $err];
    }
}
