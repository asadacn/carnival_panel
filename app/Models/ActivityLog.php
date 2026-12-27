<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the activity log. Written by App\Services\ActivityRecorder, never edited from the panel. */
class ActivityLog extends Model
{
    const UPDATED_AT = null;

    const ACTIONS = [
        'created'  => 'Added',
        'updated'  => 'Changed',
        'deleted'  => 'Deleted',
        'restored' => 'Restored',
        'login'    => 'Signed in',
        'refused'  => 'Sign-in refused',
        'exported' => 'Downloaded',
        'erased'   => 'Erased all',
    ];

    protected $guarded = [];

    protected $casts = ['changes' => 'array'];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst($this->action);
    }

    public function subjectLabel(): string
    {
        return \App\Services\ActivityRecorder::label($this->subject);
    }
}
