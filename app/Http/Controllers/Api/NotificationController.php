<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NotificationController extends ApiController
{
    // GET /api/notifications
    public function index(Request $request): JsonResponse
    {
        $query = Notification::where('user_id', $request->user()->id)->latest();

        if ($request->boolean('unread_only')) {
            $query->where('is_read', false);
        }

        $notifications = $query->paginate(20);

        return $this->success([
            'notifications' => NotificationResource::collection($notifications->getCollection()),
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'pagination'   => [
                'total'        => $notifications->total(),
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
            ],
        ]);
    }

    // POST /api/notifications/{id}/read
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = Notification::where('id', $id)
                                    ->where('user_id', $request->user()->id)
                                    ->first();

        if (!$notification) return $this->notFound('Notifikasi tidak ditemukan.');

        $notification->markAsRead();
        return $this->success(['unread_count' => $request->user()->unreadNotifications()->count()], 'Notifikasi ditandai telah dibaca.');
    }

    // POST /api/notifications/read-all
    public function markAllAsRead(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)
                    ->where('is_read', false)
                    ->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(['unread_count' => 0], 'Semua notifikasi ditandai telah dibaca.');
    }

    // DELETE /api/notifications/{id}
    public function destroy(Request $request, int $id): JsonResponse
    {
        $deleted = Notification::where('id', $id)
                               ->where('user_id', $request->user()->id)
                               ->delete();

        if (!$deleted) return $this->notFound('Notifikasi tidak ditemukan.');
        return $this->success(null, 'Notifikasi dihapus.');
    }

    // DELETE /api/notifications
    // Hapus semua notifikasi user
    public function destroyAll(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)->delete();
        return $this->success(null, 'Semua notifikasi dihapus.');
    }

    // GET /api/notifications/unread-count
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->success([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    // POST /api/admin/notifications/broadcast (Admin)
    // Kirim pengumuman ke semua user
    public function broadcast(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $validator = Validator::make($request->all(), [
            'title'   => 'required|string|max:200',
            'message' => 'required|string',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer|exists:users,id',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $query = User::where('is_active', true)->where('role', 'user');

        if ($request->filled('user_ids')) {
            $query->whereIn('id', $request->user_ids);
        }

        $users = $query->get();
        $count = 0;

        foreach ($users as $user) {
            Notification::sendToUser(
                $user->id,
                $request->title,
                $request->message,
                'announcement'
            );
            $count++;
        }

        return $this->success(
            ['sent_to' => $count],
            "Pengumuman berhasil dikirim ke {$count} pengguna."
        );
    }
}
