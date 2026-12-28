<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Geo;
use App\Support\Roles;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Clients meant in a chat message: someone writes a customer ID or a phone number and the chat shows
 * who that is. Names are not used for the cards (too many people share one), only to fill the ticket form.
 */
class ChatClients
{
    public const PER_MESSAGE = 3;
    private const MAX_WORDS = 12;

    /** @return array{ids: string[], phones: string[]} what in the text could be a customer ID or a phone number */
    public static function candidates(?string $text): array
    {
        $text = strtr((string) $text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $text = preg_replace('~https?://\S+~i', ' ', $text);
        $phones = [];
        $text = preg_replace_callback('/(?<!\d)(?:\+?88)?(01[3-9](?:[ -]?\d){8})(?!\d)/', function ($m) use (&$phones) {
            $phones[] = preg_replace('/\D/', '', $m[1]);

            return ' ';
        }, $text);
        $ids = [];
        preg_match_all('/[A-Za-z0-9](?:[A-Za-z0-9._-]*[A-Za-z0-9])?/', $text, $m);
        foreach ($m[0] as $word) {
            // plain words and small numbers (amounts, times) are not IDs
            if (ctype_digit($word) ? strlen($word) >= 5 : (strlen($word) >= 3 && preg_match('/[\d._-]/', $word))) {
                $ids[] = strtolower($word);
            }
        }

        return ['ids' => array_slice(array_values(array_unique($ids)), 0, self::MAX_WORDS), 'phones' => array_slice(array_values(array_unique($phones)), 0, self::MAX_WORDS)];
    }

    /** @param array<int, ?string> $texts @return array<int, Collection> same keys => clients meant there */
    public function find(array $texts): array
    {
        $wanted = array_map([static::class, 'candidates'], $texts);
        $ids = array_merge([], ...array_values(array_column($wanted, 'ids')));
        $phones = array_values(array_unique(array_merge([], ...array_values(array_column($wanted, 'phones')))));
        if (!$ids && !$phones) {
            return array_map(fn () => collect(), $texts);
        }
        // many IDs are stored with an @ in front, people write them either way
        $names = array_values(array_unique(array_merge($ids, array_map(fn ($id) => '@' . $id, $ids))));
        $clients = Client::query()->select('clients.*')->selectRaw(ClientListQuery::dueSql() . ' AS due_total')
            ->where(fn ($q) => $q->whereIn('username', $names)->orWhereIn('contact', $phones)->orWhereIn('secondary_contact', $phones))
            ->orderByRaw('closed_at IS NOT NULL')->orderBy('id')->limit(300)->get();

        return array_map(fn ($w) => $clients->filter(fn ($c) => in_array(ltrim(strtolower((string) $c->username), '@'), $w['ids'], true)
            || in_array((string) $c->contact, $w['phones'], true) || in_array((string) $c->secondary_contact, $w['phones'], true))->values(), $wanted);
    }

    /** The cards under each message, with only what this person may know. */
    public function cards(array $texts, User $me): array
    {
        $all = Roles::allows($me, 'clients.view') || Roles::allows($me, 'tickets.handle');
        if (!$all && !$me->technician_id) {
            return [];
        }
        $found = array_filter($this->find($texts), fn ($list) => $list->isNotEmpty());
        if (!$found) {
            return [];
        }
        $clientIds = collect($found)->flatten()->pluck('id')->unique();
        $open = Ticket::active()->whereIn('client_id', $clientIds)->orderByDesc('id')->get(['id', 'client_id', 'technician_id']);
        if (!$all) {
            // a technician: only the clients of their own open tickets
            $open = $open->where('technician_id', $me->technician_id);
        }
        $open = $open->groupBy('client_id');
        $may = ['view' => Roles::allows($me, 'clients.view'), 'due' => Roles::allows($me, 'billing.collect'), 'ticket' => Roles::allows($me, 'tickets.handle')];

        $out = [];
        foreach ($found as $key => $list) {
            $list = $all ? $list : $list->filter(fn ($c) => $open->has($c->id))->values();
            if ($list->isNotEmpty()) {
                $out[$key] = $list->take(self::PER_MESSAGE)->map(fn ($c) => $this->card($c, $may, optional($open->get($c->id))->first()))->all();
            }
        }

        return $out;
    }

    private function card(Client $c, array $may, ?Ticket $ticket): array
    {
        $at = Geo::parse($c->gps_location);
        $state = $c->closed_at ? 'Closed' : ($c->is_expired || $c->status === 'Expired' ? 'Expired' : ($c->status ?: 'Active'));

        return [
            'id'      => $c->id,
            'name'    => (string) $c->name,
            'code'    => (string) $c->username,
            'isp'     => isp_name($c->isp_code),
            'package' => (string) $c->package,
            'address' => Str::limit((string) $c->address, 80),
            'state'   => $state,
            'expires' => $c->expiration ? $c->expiration->format('d M Y') : null,
            'due'     => $may['due'] ? round((float) $c->due_total, 2) : null,
            'tel'     => preg_replace('/[^\d+]/', '', (string) $c->contact),
            'map'     => $at ? "https://www.google.com/maps/dir/?api=1&destination={$at[0]},{$at[1]}" : null,
            'url'     => $may['view'] ? route('clients.show', $c->id) : null,
            'ticket'  => $ticket ? ['id' => $ticket->id, 'url' => route('chat.ticket', $ticket->id)] : null,
        ];
    }

    /**
     * For the new ticket form: the one client the message is about, or a search text when it could be several.
     *
     * @return array{client: ?Client, search: string}
     */
    public function guess(?string $text): array
    {
        $found = $this->find([$text])[0]->whereNull('closed_at')->values();
        if ($found->count() === 1) {
            return ['client' => $found[0], 'search' => $found[0]->name];
        }
        if ($found->count() > 1) {
            $c = self::candidates($text);

            return ['client' => null, 'search' => $c['phones'][0] ?? $c['ids'][0]];
        }
        // a full name written out; the longest one wins ("Karim Uddin" before "Karim")
        $names = trim((string) $text) === '' ? collect() : Client::notClosed()->whereRaw('CHAR_LENGTH(name) >= 4')->whereRaw('LOCATE(name, ?) > 0', [$text])
            ->orderByRaw('CHAR_LENGTH(name) DESC')->limit(20)->get()
            ->filter(fn ($c) => preg_match('/(?<![\p{L}\p{M}\p{N}])' . preg_quote(trim($c->name), '/') . '(?![\p{L}\p{M}\p{N}])/iu', $text))->values();
        if ($names->isEmpty()) {
            return ['client' => null, 'search' => ''];
        }
        $same = $names->filter(fn ($c) => mb_strtolower(trim($c->name)) === mb_strtolower(trim($names[0]->name)));

        return ['client' => $same->count() === 1 ? $names[0] : null, 'search' => trim($names[0]->name)];
    }
}
