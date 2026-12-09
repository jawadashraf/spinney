<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EnquiryCategory;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Models\ReceptionCall;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceptionCall>
 */
final class ReceptionCallFactory extends Factory
{
    protected $model = ReceptionCall::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'received_by_id' => User::factory(),
            'caller_name' => fake()->name(),
            'phone' => '07700 900'.fake()->numerify('###'),
            'category' => fake()->randomElement(EnquiryCategory::cases()),
            'reason' => fake()->sentence(),
            'is_urgent' => false,
            'routing' => ReceptionRouting::SpecificLiaison,
            'assigned_user_id' => User::factory(),
            'status' => ReceptionCallStatus::Transferring,
        ];
    }

    public function toAnyLiaison(): self
    {
        return $this->state([
            'routing' => ReceptionRouting::AnyLiaison,
            'assigned_user_id' => null,
        ]);
    }

    public function needingCallBack(): self
    {
        return $this->state(['status' => ReceptionCallStatus::CallBack]);
    }
}
