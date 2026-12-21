<?php

namespace App\Services\Communication;

use Illuminate\Support\Facades\Cache;

/**
 * Typing indicators and online presence kept in the cache (short TTL). Nothing is persisted;
 * values are only shown to people who may read the conversation (or contact the person).
 */
class Presence
{
    public function __construct(protected CommunicationSettings $settings) {}

    public function touch(int $userId): void
    {
        if ($this->settings->presenceEnabled()) {
            Cache::put("msg:seen:{$userId}", now()->getTimestamp(), (int) config('communication.realtime.presence_ttl_seconds'));
        }
    }

    public function isOnline(int $userId): bool
    {
        return $this->settings->presenceEnabled() && Cache::has("msg:seen:{$userId}");
    }

    public function typing(int $conversationId, int $userId): void
    {
        $key = "msg:typing:{$conversationId}";
        $ttl = (int) config('communication.realtime.typing_ttl_seconds');
        $now = now()->getTimestamp();
        $typing = array_filter((array) Cache::get($key, []), fn ($until) => $until > $now);
        $typing[$userId] = $now + $ttl;
        Cache::put($key, $typing, $ttl);
    }

    public function stopTyping(int $conversationId, int $userId): void
    {
        $key = "msg:typing:{$conversationId}";
        $typing = (array) Cache::get($key, []);
        unset($typing[$userId]);
        Cache::put($key, $typing, (int) config('communication.realtime.typing_ttl_seconds'));
    }

    /**
     * @return list<int>
     */
    public function typingUsers(int $conversationId, int $exceptUserId): array
    {
        $now = now()->getTimestamp();

        return array_values(array_map('intval', array_keys(array_filter(
            (array) Cache::get("msg:typing:{$conversationId}", []),
            fn ($until, $id) => $until > $now && (int) $id !== $exceptUserId,
            ARRAY_FILTER_USE_BOTH,
        ))));
    }
}
