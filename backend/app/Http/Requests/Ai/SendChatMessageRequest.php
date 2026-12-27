<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class SendChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.config('ai.max_message_length')],
            // La pertenencia se comprueba en el controlador (404 si es ajena).
            'conversation_id' => ['nullable', 'integer'],
            'language' => ['nullable', 'in:es,en'],
        ];
    }
}
