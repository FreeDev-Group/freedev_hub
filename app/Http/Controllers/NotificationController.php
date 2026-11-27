<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Marks the notification as read and follows its link (same host only).
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        $url = (string) ($notification->data['url'] ?? '');
        $host = parse_url($url, PHP_URL_HOST);

        $relative = $host === null && str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\');

        return $url !== '' && ($relative || $host === $request->getHost())
            ? redirect()->to($url)
            : redirect()->route('notifications.index');
    }
}
