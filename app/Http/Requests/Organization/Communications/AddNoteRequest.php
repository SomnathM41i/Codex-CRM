<?php

namespace App\Http\Requests\Organization\Communications;

class AddNoteRequest extends CommunicationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'corrects_note_id' => ['nullable', 'integer'],
        ];
    }
}
