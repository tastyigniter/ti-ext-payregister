<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\PayRegister\Models\PaymentLog;
use Override;

class PaymentLogFactory extends Factory
{
    protected $model = PaymentLog::class;

    #[Override]
    public function definition(): array
    {
        return [
            'message' => fake()->sentence,
            'payment_code' => fake()->word,
            'payment_name' => fake()->name,
            'is_success' => true,
            'request' => [],
            'response' => [],
            'is_refundable' => false,
        ];
    }
}
