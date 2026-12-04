<?php

namespace App\Http\Responses\Profile;

use Illuminate\Contracts\Support\Responsable;
use Inertia\Inertia;

final readonly class MeShowResponse implements Responsable
{
    /**
     * @param  array<string, mixed>  $profile
     * @param  list<array<string, mixed>>  $picks
     */
    public function __construct(
        private array $profile,
        private array $picks,
        private ?string $status = null,
    ) {}

    public function toResponse($request)
    {
        return Inertia::render('Profile/Show', [
            'profile' => $this->profile,
            'picks' => $this->picks,
            'status' => $this->status,
        ])->toResponse($request);
    }
}
