<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use App\Support\DeveloperAccess;
use App\Support\WorkspaceAvailability;
use Illuminate\Auth\Access\Response;
use Illuminate\Http\Request;

class DocumentPolicy
{
    public function create(User $user): Response
    {
        return WorkspaceAvailability::enabled() && $user->suspended_at === null && $user->hasVerifiedEmail()
            && ($user->role === 'member' || DeveloperAccess::hasSession($user, app(Request::class)))
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manage(User $user, Document $document): Response
    {
        return $user->id === $document->user_id && ! AccountDeletionLedger::documentDeleted($document->id)
            ? $this->create($user)
            : Response::denyAsNotFound();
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
