<?php

namespace App\Services;

use RuntimeException;

/**
 * Minimal RouterOS API client (TCP 8728, RouterOS 6.43+ login), enough to read a few menus.
 * Protocol: a sentence is a list of length-prefixed words ending with an empty word; replies are
 * "!re" sentences ending with "!done" ("!trap" = error, "!fatal" = connection closed).
 */
class RouterOsApi
{
    /** @var resource|null */
    private $stream;

    /** @param resource|null $stream an already open stream (tests) */
    public function __construct($stream = null)
    {
        $this->stream = $stream;
    }

    public static function connect(string $host, int $port, string $user, string $password, float $timeout = 3.0): self
    {
        $errno = 0;
        $errstr = '';
        $stream = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (!$stream) {
            throw new RuntimeException("Cannot reach the MikroTik API at {$host}:{$port} ({$errstr}). Is /ip service \"api\" enabled for this PC?");
        }
        stream_set_timeout($stream, (int) ceil($timeout));

        $api = new self($stream);
        $api->login($user, $password);

        return $api;
    }

    public function login(string $user, string $password): void
    {
        try {
            $this->command('/login', ['name' => $user, 'password' => $password]);
        } catch (RuntimeException $e) {
            throw new RuntimeException('MikroTik API login failed: check the API user name and password. (' . $e->getMessage() . ')');
        }
    }

    /**
     * Run a command and return its "!re" rows as arrays of attribute => value.
     * $args become "=key=value" words (".proplist" too: "=.proplist=a,b"); "?query" keys and ".tag" are sent as they are.
     */
    public function command(string $path, array $args = []): array
    {
        $words = [$path];
        foreach ($args as $key => $value) {
            if ($key[0] === '?' || $key === '.tag') {
                $words[] = "{$key}={$value}";          // query word / tag
            } else {
                $words[] = "={$key}={$value}";         // attribute, including "=.proplist=a,b"
            }
        }
        $this->writeSentence($words);

        $rows = [];
        while (true) {
            $sentence = $this->readSentence();
            $type = array_shift($sentence);
            $attrs = self::attributes($sentence);

            if ($type === '!re') {
                $rows[] = $attrs;
            } elseif ($type === '!done') {
                return $rows;
            } elseif ($type === '!trap') {
                // a trap is followed by !done; read it so the connection stays usable
                $this->readSentence();
                throw new RuntimeException($attrs['message'] ?? 'MikroTik API error');
            } elseif ($type === '!fatal') {
                throw new RuntimeException('MikroTik closed the API connection: ' . implode(' ', $sentence));
            }
        }
    }

    public function close(): void
    {
        if ($this->stream) {
            @fclose($this->stream);
            $this->stream = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /** Length prefix of one word (RouterOS API encoding). */
    public static function encodeLength(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        if ($len < 0x4000) {
            return pack('n', $len | 0x8000);
        }
        if ($len < 0x200000) {
            $v = $len | 0xC00000;

            return chr(($v >> 16) & 0xFF) . chr(($v >> 8) & 0xFF) . chr($v & 0xFF);
        }
        if ($len < 0x10000000) {
            return pack('N', $len | 0xE0000000);
        }

        return chr(0xF0) . pack('N', $len);
    }

    public static function encodeSentence(array $words): string
    {
        $out = '';
        foreach ($words as $word) {
            $out .= self::encodeLength(strlen($word)) . $word;
        }

        return $out . chr(0);
    }

    private function writeSentence(array $words): void
    {
        $data = self::encodeSentence($words);
        if (@fwrite($this->stream, $data) !== strlen($data)) {
            throw new RuntimeException('Could not send to the MikroTik API.');
        }
    }

    private function readSentence(): array
    {
        $words = [];
        while (true) {
            $len = $this->readLength();
            if ($len === 0) {
                return $words;
            }
            $words[] = $this->readBytes($len);
        }
    }

    private function readLength(): int
    {
        $b = ord($this->readBytes(1));
        if (($b & 0x80) === 0x00) {
            return $b;
        }
        if (($b & 0xC0) === 0x80) {
            return (($b & 0x3F) << 8) + ord($this->readBytes(1));
        }
        if (($b & 0xE0) === 0xC0) {
            $rest = $this->readBytes(2);

            return (($b & 0x1F) << 16) + (ord($rest[0]) << 8) + ord($rest[1]);
        }
        if (($b & 0xF0) === 0xE0) {
            $rest = $this->readBytes(3);

            return (($b & 0x0F) << 24) + (ord($rest[0]) << 16) + (ord($rest[1]) << 8) + ord($rest[2]);
        }

        return unpack('N', $this->readBytes(4))[1];
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->stream, $n - strlen($buf));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->stream);
                throw new RuntimeException(!empty($meta['timed_out']) ? 'The MikroTik API did not answer in time.' : 'The MikroTik API connection was closed.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    /** "=name=value" words -> ['name' => 'value'] (value may contain "="). */
    private static function attributes(array $words): array
    {
        $attrs = [];
        foreach ($words as $word) {
            if (strlen($word) > 1 && $word[0] === '=') {
                $pos = strpos($word, '=', 1);
                if ($pos !== false) {
                    $attrs[substr($word, 1, $pos - 1)] = substr($word, $pos + 1);
                }
            } elseif (strpos($word, '=') !== false) {
                [$k, $v] = explode('=', $word, 2);
                $attrs[$k] = $v;
            }
        }

        return $attrs;
    }
}
