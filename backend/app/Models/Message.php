<?php

namespace App\Models;

use App\Casts\EncryptedText;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'sender', 'content', 'intent', 'prompt_version'];

    protected $casts = ['content' => EncryptedText::class];
}
