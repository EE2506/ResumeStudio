<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DocumentPolicy
{
    public function create(User $user): Response
    {
        return app()->environment('local', 'testing') && $user->role === 'member' && $user->hasVerifiedEmail()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manage(User $user, Document $document): Response
    {
        return $user->id === $document->user_id ? $this->create($user) : Response::denyAsNotFound();
    }

    public function view(User $user, Document $document): Response
    {
        return $document->archived_at === null && ! $document->trashed()
            ? $this->manage($user, $document)
            : Response::denyAsNotFound();
    }

    public function update(User $user, Document $document): Response
    {
        return $this->view($user, $document);
    }
}
