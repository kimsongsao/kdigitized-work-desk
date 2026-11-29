<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\UpdateTicket;
use App\Enums\TicketStatus;
use App\Http\Requests\BulkUpdateTicketsRequest;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;

class TicketBulkUpdateController extends Controller
{
    /**
     * Apply one change (status, priority or assignee) to every selected ticket the user may change.
     *
     * Each ticket goes through the same update action as the ticket page, so SLA clocks, the activity log,
     * notifications and workflows behave exactly as for a single update. Tickets the user may not change,
     * or whose status cannot move to the new one, are skipped.
     */
    public function __invoke(BulkUpdateTicketsRequest $request, UpdateTicket $updateTicket): RedirectResponse
    {
        $user = $request->user();
        [$field, $value] = $request->change();

        $tickets = Ticket::visibleTo($user)->whereKey($request->validated('tickets'))->get();
        $updated = 0;
        $skipped = 0;

        foreach ($tickets as $ticket) {
            $allowed = $field === 'assignee_id'
                ? $user->can('assign', $ticket)
                : $user->can('update', $ticket) && ($field !== 'status' || $ticket->status->canTransitionTo(TicketStatus::from($value)));

            if (! $allowed) {
                $skipped++;

                continue;
            }

            $updateTicket->handle($ticket, [$field => $value], $user);

            if ($ticket->wasChanged($field)) {
                $updated++;
            }
        }

        $skipped += count($request->validated('tickets')) - $tickets->count();

        $message = trans_choice('{0} No tickets needed changing.|{1} 1 ticket updated.|[2,*] :count tickets updated.', $updated, ['count' => $updated]);

        if ($skipped > 0) {
            $message .= ' '.trans_choice('{1} 1 ticket was skipped because you cannot make that change to it.|[2,*] :count tickets were skipped because you cannot make that change to them.', $skipped, ['count' => $skipped]);
        }

        return back()->with('status', $message);
    }
}
