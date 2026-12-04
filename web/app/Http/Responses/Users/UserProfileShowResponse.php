<?php

namespace App\Http\Responses\Users;

use Illuminate\Contracts\Support\Responsable;
use Inertia\Inertia;

final readonly class UserProfileShowResponse implements Responsable
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(private array $payload) {}

    public function toResponse($request)
    {
        return Inertia::render('Users/Show', $this->payload)->toResponse($request);
    }
}
