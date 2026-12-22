<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Tests\Payments\Fixtures\TestPayment;
use Override;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->name,
            'code' => fake()->word,
            'class_name' => TestPayment::class,
            'description' => fake()->text,
            'data' => [],
            'priority' => fake()->randomNumber(),
            'status' => 1,
        ];
    }
}
