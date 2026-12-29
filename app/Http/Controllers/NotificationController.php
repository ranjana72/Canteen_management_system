<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Management page — DataTable loads rows via notifications.data
     * Route: GET /{role}/notifications
     */
    public function index()
    {
        $view = Auth::user()->role === 'admin'
            ? 'admin.notifications.index'
            : 'kitchen.notifications.index';

        return view($view);
    }

    /**
     * Student: full list of active notifications
     * (global announcements + this student's personal notifications)
     * Route: GET /student/notifications
     */
    public function studentIndex()
    {
        $notifications = Notification::visibleTo(Auth::id())
            ->latest()
            ->get();

        return view('student.notifications.index', compact('notifications'));
    }

    /**
     * JSON feed for the DataTable
     * Only global announcements — personal "order ready" notifications
     * are auto-generated and would just clutter the management list.
     * Route: GET /{role}/notifications/data
     */
    public function data()
    {
        $notifications = Notification::with('creator')
            ->whereNull('user_id')
            ->latest()
            ->get()
            ->map(function ($n) {
                return [
                    'id'         => $n->id,
                    'title'      => $n->title,
                    'message'    => $n->message,
                    'is_active'  => $n->is_active,
                    'creator'    => $n->creator->name ?? '—',
                    'can_manage' => Auth::user()->role === 'admin' || $n->created_by === Auth::id(),
                    'created_at' => $n->created_at->format('M j, Y g:i A'),
                ];
            });

        return response()->json(['data' => $notifications]);
    }

    /**
     * Create a new notification (called from the modal via AJAX)
     * Route: POST /{role}/notifications
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'     => 'required|string|max:150',
            'message'   => 'required|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $notification = Notification::create([
            'created_by' => Auth::id(),
            'title'      => $validated['title'],
            'message'    => $validated['message'],
            'is_active'  => $request->boolean('is_active', true),
        ]);

        return response()->json(['success' => true, 'notification' => $notification]);
    }

    /**
     * Update an existing notification (called from the modal via AJAX)
     * Route: PUT /{role}/notifications/{notification}
     */
    public function update(Request $request, Notification $notification)
    {
        abort_if(!is_null($notification->user_id), 403, 'Personal notifications cannot be edited.');
        abort_unless(
            Auth::user()->role === 'admin' || $notification->created_by === Auth::id(),
            403,
            'You do not have permission to edit this notification.'
        );

        $validated = $request->validate([
            'title'     => 'required|string|max:150',
            'message'   => 'required|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $notification->update([
            'title'     => $validated['title'],
            'message'   => $validated['message'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json(['success' => true, 'notification' => $notification]);
    }

    /**
     * Delete a notification (called via SweetAlert2 confirm + AJAX)
     * Route: DELETE /{role}/notifications/{notification}
     */
    public function destroy(Notification $notification)
    {
        abort_if(!is_null($notification->user_id), 403, 'Personal notifications cannot be deleted.');
        abort_unless(
            Auth::user()->role === 'admin' || $notification->created_by === Auth::id(),
            403,
            'You do not have permission to delete this notification.'
        );

        $notification->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Active notifications for the student bell dropdown (shared partial)
     * Global announcements + this student's personal notifications.
     * Route: GET /notifications/active
     */
    public function active()
    {
        $notifications = Notification::visibleTo(Auth::id())
            ->latest()
            ->take(10)
            ->get();

        return response()->json(['data' => $notifications]);
    }
}