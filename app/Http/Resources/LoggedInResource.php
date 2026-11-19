<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class LoggedInResource extends JsonResource
{
    /**
     * The contract has no `data` wrapper around this response.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Create a new resource instance.
     */
    public function __construct(User $user, private string $token)
    {
        parent::__construct($user);
    }

    /**
     * Give the user a new token and answer with it.
     *
     * The status is set by hand because a resource answers 201 for a model
     * created in this request, and the contract says 200.
     */
    public static function issueFor(User $user): JsonResponse
    {
        return (new self($user, $user->createToken('web')->plainTextToken))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token,
            'user' => UserResource::make($this->resource),
        ];
    }
}
