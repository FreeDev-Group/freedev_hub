<?php

namespace App\Actions\Communication;

use App\Enums\ChannelKind;
use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\Notifications\CommunicationNotifications;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates an additional project or cohort channel (project leads, cohort mentors, moderators), or
 * renames a channel and changes its topic. Default channels keep their purpose (kind).
 * Members of the scope are told about a new channel.
 */
class SaveChannel
{
    public function __construct(protected CommunicationAccess $access, protected CommunicationNotifications $notifications) {}

    /**
     * @param  array{name?: string, topic?: ?string, kind?: string}  $input
     */
    public function create(User $actor, ConversationType $type, int $scopeId, array $input): Conversation
    {
        if (! $type->isChannel() || ! $this->access->canCreateChannel($actor, $type, $scopeId)) {
            throw new AuthorizationException;
        }

        $data = $this->validate($input, true);
        $column = $type === ConversationType::Project ? 'project_id' : 'cohort_id';
        $slug = Str::limit(Str::slug($data['name']), 50, '') ?: 'channel';

        if (Conversation::where($column, $scopeId)->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => __('A channel with this name already exists.')]);
        }

        return DB::transaction(function () use ($actor, $type, $column, $scopeId, $slug, $data) {
            $channel = Conversation::create([
                'type' => $type, 'kind' => ChannelKind::from($data['kind']), 'slug' => $slug, $column => $scopeId,
                'name' => $data['name'], 'topic' => $data['topic'] ?? null, 'created_by' => $actor->id,
            ])->load(['project', 'cohort']);

            $this->notifications->channelCreated($channel, $actor);

            return $channel;
        });
    }

    /**
     * @param  array{name?: string, topic?: ?string}  $input
     */
    public function update(User $actor, Conversation $channel, array $input): Conversation
    {
        if (! $channel->type->isChannel() || ! $this->access->canManage($actor, $channel)) {
            throw new AuthorizationException;
        }

        $data = $this->validate($input, false);
        $channel->forceFill(['name' => $data['name'], 'topic' => $data['topic'] ?? null])->save();

        return $channel;
    }

    /**
     * @return array{name: string, topic: ?string, kind: string}
     */
    protected function validate(array $input, bool $creating): array
    {
        return Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'topic' => ['nullable', 'string', 'max:255'],
            'kind' => [$creating ? 'required' : 'nullable', Rule::in(array_map(fn ($k) => $k->value, ChannelKind::creatable()))],
        ], [], ['name' => __('channel name'), 'topic' => __('topic'), 'kind' => __('purpose')])->validate() + ['topic' => null, 'kind' => ChannelKind::Custom->value];
    }
}
