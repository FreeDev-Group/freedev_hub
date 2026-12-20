<?php

namespace App\Actions\Meetings;

use App\Models\Meeting;
use App\Models\MeetingPrivateNote;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/** One encrypted note per meeting and author; an empty note removes it. */
class SavePrivateNote
{
    public function handle(User $author, Meeting $meeting, ?string $body): ?MeetingPrivateNote
    {
        $data = Validator::make(['body' => $body], ['body' => ['nullable', 'string', 'max:5000']])->validate();

        if (blank($data['body'])) {
            MeetingPrivateNote::where('meeting_id', $meeting->id)->where('author_id', $author->id)->delete();

            return null;
        }

        return MeetingPrivateNote::updateOrCreate(['meeting_id' => $meeting->id, 'author_id' => $author->id], ['body' => $data['body']]);
    }
}
