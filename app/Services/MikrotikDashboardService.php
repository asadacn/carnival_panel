<?php

namespace App\Services;

use RuntimeException;

/**
 * Router dashboard: health and uplink of the MikroTik, read over its API with the panel's
 * read-only login. Only the fields shown are asked for (.proplist), so no secret is ever read.
 */
class MikrotikDashboardService
{
    private $usage;

    public function __construct(MikrotikUsageService $usage)
    {
        $this->usage = $usage;
    }

    public function snapshot(): array
    {
        $api = $this->usage->api();
        try {
            $res = $api->command('/system/resource/print', [
                '.proplist' => 'uptime,version,cpu-load,free-memory,total-memory,free-hdd-space,total-hdd-space,board-name,cpu-count',
            ])[0] ?? [];

            $health = [];
            try {
                foreach ($api->command('/system/health/print') as $row) {
                    if (isset($row['name'], $row['value'])) {          // RouterOS 7: one row per sensor
                        $health[$row['name']] = $row['value'];
                    } else {                                           // RouterOS 6: one row, sensors as fields
                        $health = array_merge($health, array_diff_key($row, ['.id' => 1]));
                    }
                }
            } catch (RuntimeException $e) {
                // some boards have no health menu
            }

            $board = [];
            try {
                $board = $api->command('/system/routerboard/print', ['.proplist' => 'model,current-firmware,upgrade-firmware'])[0] ?? [];
            } catch (RuntimeException $e) {
            }

            $uplinks = [];
            foreach ($api->command('/interface/pppoe-client/print', ['.proplist' => 'name,running,disabled']) as $if) {
                $name = $if['name'] ?? '';
                $link = ['name' => $name, 'running' => ($if['running'] ?? '') === 'true', 'disabled' => ($if['disabled'] ?? '') === 'true',
                         'status' => null, 'uptime' => null, 'address' => null, 'rx_bps' => null, 'tx_bps' => null];
                if ($link['running']) {
                    try {
                        $mon = $api->command('/interface/pppoe-client/monitor', ['numbers' => $name, 'once' => ''])[0] ?? [];
                        $link['status'] = $mon['status'] ?? null;
                        $link['uptime'] = $mon['uptime'] ?? null;
                        $link['address'] = $mon['local-address'] ?? null;
                    } catch (RuntimeException $e) {
                    }
                    try {
                        $tr = $api->command('/interface/monitor-traffic', ['interface' => $name, 'once' => ''])[0] ?? [];
                        $link['rx_bps'] = isset($tr['rx-bits-per-second']) ? (int) $tr['rx-bits-per-second'] : null;
                        $link['tx_bps'] = isset($tr['tx-bits-per-second']) ? (int) $tr['tx-bits-per-second'] : null;
                    } catch (RuntimeException $e) {
                    }
                }
                $uplinks[] = $link;
            }

            $bound = count($api->command('/ip/dhcp-server/lease/print', ['?status' => 'bound', '.proplist' => 'address']));
        } finally {
            $api->close();
        }

        $totalMem = (int) ($res['total-memory'] ?? 0);
        $totalHdd = (int) ($res['total-hdd-space'] ?? 0);

        return [
            'board'          => $board['model'] ?? ($res['board-name'] ?? 'MikroTik'),
            'version'        => $res['version'] ?? null,
            'uptime'         => $res['uptime'] ?? null,
            'cpu_load'       => isset($res['cpu-load']) ? (int) $res['cpu-load'] : null,
            'cpu_count'      => isset($res['cpu-count']) ? (int) $res['cpu-count'] : null,
            'memory_used'    => $totalMem ? round(100 - ((int) ($res['free-memory'] ?? 0)) * 100 / $totalMem) : null,
            'disk_used'      => $totalHdd ? round(100 - ((int) ($res['free-hdd-space'] ?? 0)) * 100 / $totalHdd) : null,
            'temperature'    => $health['temperature'] ?? ($health['cpu-temperature'] ?? null),
            'voltage'        => $health['voltage'] ?? null,
            'firmware'       => $board['current-firmware'] ?? null,
            'firmware_newer' => (isset($board['current-firmware'], $board['upgrade-firmware']) && $board['current-firmware'] !== $board['upgrade-firmware'])
                ? $board['upgrade-firmware'] : null,
            'uplinks'        => $uplinks,
            'dhcp_bound'     => $bound,
        ];
    }

    /** "2d2h37m44s" -> "2 days 2 h 37 min" */
    /**
     * What the panel's own router login may do: its group and whether that group can read passwords
     * ("sensitive") or change the router ("write"). Null when it cannot be read.
     */
    public function loginCheck(): ?array
    {
        $user = (string) ($this->usage->apiSettings()['user'] ?? '');
        if ($user === '') {
            return null;
        }
        $api = $this->usage->api();
        try {
            $u = $api->command('/user/print', ['?name' => $user, '.proplist' => 'name,group']);
            $groupName = (string) ($u[0]['group'] ?? '');
            if ($groupName === '') {
                return null;
            }
            $g = $api->command('/user/group/print', ['?name' => $groupName, '.proplist' => 'name,policy']);
        } finally {
            $api->close();
        }
        // "local,ssh,read,...,!write,!sensitive": a policy is on unless it starts with "!"
        $on = array_values(array_filter(array_map('trim', explode(',', (string) ($g[0]['policy'] ?? ''))), fn ($p) => $p !== '' && $p[0] !== '!'));

        return [
            'user'      => $user,
            'group'     => $groupName,
            'policies'  => $on,
            'sensitive' => in_array('sensitive', $on, true),
            'write'     => in_array('write', $on, true) || in_array('policy', $on, true),
            'ssh'       => in_array('ssh', $on, true),
            'api'       => in_array('api', $on, true),
        ];
    }

    public static function humanUptime(?string $uptime): ?string
    {
        if (!$uptime || !preg_match_all('/(\d+)([wdhms])/', $uptime, $m, PREG_SET_ORDER)) {
            return $uptime;
        }
        $parts = [];
        $days = 0;
        foreach ($m as [, $n, $unit]) {
            if ($unit === 'w') {
                $days += 7 * (int) $n;
            } elseif ($unit === 'd') {
                $days += (int) $n;
            } elseif ($unit === 'h') {
                $parts[] = (int) $n . ' h';
            } elseif ($unit === 'm') {
                $parts[] = (int) $n . ' min';
            }
        }
        if ($days) {
            array_unshift($parts, $days . ' day' . ($days > 1 ? 's' : ''));
        }

        return $parts ? implode(' ', array_slice($parts, 0, 3)) : $uptime;
    }
}
