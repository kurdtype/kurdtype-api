<?php

namespace App\Events;

use App\Enums\LeaderboardPeriod;
use App\Http\Resources\LeaderboardEntryResource;
use App\Services\LeaderboardService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells everyone watching a board that its top 50 changed.
 *
 * The table is read when the queue sends the event rather than when the score
 * arrives, so that two updates sent out of order cannot leave an old table on
 * screen. The payload is the contract's LeaderboardEvent.
 */
class LeaderboardUpdated implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $duration, public LeaderboardPeriod $period) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel("leaderboard.{$this->duration}")];
    }

    /**
     * The name in the contract, without the class's namespace.
     */
    public function broadcastAs(): string
    {
        return 'LeaderboardUpdated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array{duration: int, period: string, top: array<int, array<string, mixed>>}
     */
    public function broadcastWith(): array
    {
        $top = app(LeaderboardService::class)->top($this->duration, $this->period);

        return [
            'duration' => $this->duration,
            'period' => $this->period->value,
            'top' => LeaderboardEntryResource::collection($top)->resolve(),
        ];
    }
}
