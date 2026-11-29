<?php

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAssigned;
use Illuminate\Support\Facades\Notification;

test('staff can change the status of several tickets at once, skipping disallowed transitions', function () {
    $agent = User::factory()->agent()->create();
    $open = Ticket::factory()->count(2)->create();
    $closed = Ticket::factory()->status(TicketStatus::Closed)->create();

    $this->actingAs($agent)
        ->from(route('tickets.index'))
        ->patch(route('tickets.bulk-update'), ['tickets' => [...$open->modelKeys(), $closed->id], 'change' => 'status:in_progress'])
        ->assertRedirect(route('tickets.index'))
        ->assertSessionHas('status', '2 tickets updated. 1 ticket was skipped because you cannot make that change to it.');

    expect($open->map->fresh()->pluck('status')->unique()->all())->toBe([TicketStatus::InProgress])
        ->and($closed->fresh()->status)->toBe(TicketStatus::Closed)
        ->and($open->first()->activities()->count())->toBeGreaterThan(0);
});

test('staff can assign several tickets to someone, who is notified', function () {
    Notification::fake();
    $agent = User::factory()->agent()->create();
    $colleague = User::factory()->agent()->create();
    $tickets = Ticket::factory()->count(2)->create();

    $this->actingAs($agent)->patch(route('tickets.bulk-update'), ['tickets' => $tickets->modelKeys(), 'change' => "assignee:{$colleague->id}"])
        ->assertSessionHas('status', '2 tickets updated.');

    expect($tickets->map->fresh()->pluck('assignee_id')->unique()->all())->toBe([$colleague->id]);
    Notification::assertSentToTimes($colleague, TicketAssigned::class, 2);
});

test('staff can assign tickets to themselves or unassign them', function () {
    $agent = User::factory()->agent()->create();
    $ticket = Ticket::factory()->create();

    $this->actingAs($agent)->patch(route('tickets.bulk-update'), ['tickets' => [$ticket->id], 'change' => 'assignee:me']);
    expect($ticket->fresh()->assignee_id)->toBe($agent->id);

    $this->actingAs($agent)->patch(route('tickets.bulk-update'), ['tickets' => [$ticket->id], 'change' => 'assignee:none']);
    expect($ticket->fresh()->assignee_id)->toBeNull();
});

test('tickets the user cannot see are skipped', function () {
    $agent = User::factory()->withPermissions([Permission::TicketsManage->value, Permission::TicketsWork->value])->create();
    $mine = Ticket::factory()->assigned($agent)->create(['priority' => TicketPriority::Low]);
    $hidden = Ticket::factory()->create(['priority' => TicketPriority::Low]);

    $this->actingAs($agent)->patch(route('tickets.bulk-update'), ['tickets' => [$mine->id, $hidden->id], 'change' => 'priority:critical'])
        ->assertSessionHas('status', '1 ticket updated. 1 ticket was skipped because you cannot make that change to it.');

    expect($mine->fresh()->priority)->toBe(TicketPriority::Critical)
        ->and($hidden->fresh()->priority)->toBe(TicketPriority::Low);
});

test('a bulk change needs the permission for that kind of change', function () {
    $assigner = User::factory()->withPermissions([Permission::TicketsViewAll->value, Permission::TicketsAssign->value])->create();
    $ticket = Ticket::factory()->create();

    $this->actingAs($assigner)->patch(route('tickets.bulk-update'), ['tickets' => [$ticket->id], 'change' => 'status:resolved'])
        ->assertSessionHasErrors(['change' => 'You are not allowed to make this change.']);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);
});

test('requesters cannot use bulk actions', function () {
    $requester = User::factory()->create();
    $ticket = Ticket::factory()->for($requester, 'requester')->create();

    $this->actingAs($requester)->patch(route('tickets.bulk-update'), ['tickets' => [$ticket->id], 'change' => 'priority:critical'])
        ->assertForbidden();
});

test('bulk changes are validated', function (array $input, string $field) {
    $agent = User::factory()->agent()->create();
    $ticket = Ticket::factory()->create();

    $this->actingAs($agent)->patch(route('tickets.bulk-update'), ['tickets' => [$ticket->id], ...$input])
        ->assertSessionHasErrors($field);
})->with([
    'no tickets' => [['tickets' => [], 'change' => 'status:resolved'], 'tickets'],
    'unknown status' => [['change' => 'status:archived'], 'change'],
    'unknown field' => [['change' => 'subject:hello'], 'change'],
    'requester as assignee' => [fn () => ['change' => 'assignee:'.User::factory()->create()->id], 'change'],
]);

test('the ticket list offers bulk actions to staff only', function () {
    $requester = User::factory()->create();
    Ticket::factory()->for($requester, 'requester')->create();

    $this->actingAs(User::factory()->agent()->create())->get(route('tickets.index'))
        ->assertOk()
        ->assertSee('data-bulk-bar', escape: false)
        ->assertSee('Assigned to me');

    $this->actingAs($requester)->get(route('tickets.index'))
        ->assertOk()
        ->assertDontSee('data-bulk-bar', escape: false);
});
