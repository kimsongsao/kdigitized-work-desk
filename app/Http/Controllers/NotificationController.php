<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /**
     * List the user's notifications.
     */
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(20),
        ]);
    }

    /**
     * Mark the notification as read and open the ticket or task it refers to.
     */
    public function show(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        return match (true) {
            isset($notification->data['ticket_id']) => redirect()->route('tickets.show', $notification->data['ticket_id']),
            isset($notification->data['task_id']) => redirect()->route('tasks.show', $notification->data['task_id']),
            default => redirect()->route('notifications.index'),
        };
    }

    /**
     * Mark all of the user's notifications as read.
     */
    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('All notifications marked as read.'));
    }
}
