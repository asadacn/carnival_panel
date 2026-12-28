<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Support\Str;

/**
 * Closing a ticket, the same way from the office ticket screen and from a technician's phone:
 * status + closed_at, timeline line, a finished install switches the client to Active, and
 * the client gets an SMS (the standard one, or the text staff / AI wrote).
 */
class TicketCloser
{
    /**
     * @return array{install_note: string, problems: string[]}
     */
    public function close(Ticket $ticket, string $note = '', ?string $smsText = null, bool $sendSms = true): array
    {
        $previous = $ticket->status;
        $ticket->forceFill(['status' => 'closed', 'closed_at' => now()])->save();

        $note = trim($note);
        $ticket->log('Closed', $note !== '' ? Str::limit($note, 500) : "Status changed from {$previous} to closed.");

        // a closed install ticket switches the client from Pending to Active (once it has its customer ID)
        $installNote = '';
        $client = $ticket->client;
        if ($ticket->isNewConnection() && $client && $client->isPending()) {
            if ($client->activateIfReady()) {
                $ticket->log('Client activated', 'Installed and customer ID present: client is now Active.');
                $installNote = ' The client is now Active';
            } elseif (!$client->hasCustomerId()) {
                $installNote = '. The client stays Pending until the customer ID is added';
            }
        } elseif ($ticket->isNewConnection() && $client && $client->hasCustomerId()
            && in_array($client->status, ['Expired', 'Registered'], true) && !$client->closed_at) {
            // install finished for a client we already had (e.g. merged after its ID matched): the line is live now
            $client->forceFill(['status' => 'Active'])->save();
            $ticket->log('Client activated', 'New connection installed: client is now Active.');
            $installNote = ' The client is now Active';
        }

        $problems = [];
        if ($client && $sendSms) {
            $notifier = app(TicketNotifier::class);
            $smsText = trim(preg_replace('/\s+/u', ' ', (string) $smsText));
            $sent = $notifier->sms($client, ($smsText !== '' ? Str::limit($smsText, 300, '') : $notifier->closedSms($ticket)) . app(TicketRatings::class)->smsLine($ticket));

            if ($sent === null) {
                $problems[] = 'the client has no phone number, so no SMS was sent';
            } elseif ($sent === false) {
                $problems[] = 'the SMS to the client failed';
            }
        }

        return ['install_note' => $installNote, 'problems' => $problems];
    }
}
