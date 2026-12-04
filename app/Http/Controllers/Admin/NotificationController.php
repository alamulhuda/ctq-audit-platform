<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $items = $user->notifications()
            ->latest()
            ->limit(15)
            ->get()
            ->map(function ($n): array {
                $data = is_array($n->data) ? $n->data : [];

                return [
                    'id' => $n->id,
                    'read' => $n->read_at !== null,
                    'severity' => $data['severity'] ?? 'info',
                    'event' => $data['event'] ?? 'created',
                    'title' => $data['title'] ?? 'Notifikasi RQC',
                    'message' => $data['message'] ?? '',
                    'inspection_id' => $data['inspection_id'] ?? null,
                    'has_stop_line' => (bool) ($data['has_stop_line'] ?? false),
                    'is_overflow' => (bool) ($data['is_overflow'] ?? false),
                    'created_at' => $n->created_at?->format('d M Y H:i'),
                    'relative' => $n->created_at?->diffForHumans(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'items' => $items,
        ]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($notificationId)
            ->first();

        if ($notification && $notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'unread_count' => 0,
        ]);
    }
}
