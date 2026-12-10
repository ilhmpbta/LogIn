<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RuleSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rules = [
            [
                'rule_id' => 'RULE-SSH-01',
                'name' => 'Potential SSH Brute Force Attack',
                'severity' => 'HIGH',
                'event_type' => 'SSH_LOGIN_FAILED',
                'log_type' => 'auth_log',
                'threshold' => 5,
                'window_seconds' => 60,
                'is_active' => true,
            ],
            [
                'rule_id' => 'RULE-SQLI-04',
                'name' => 'Potential SQL Injection Attempt',
                'severity' => 'HIGH',
                'event_type' => 'SQLI_ATTEMPT',
                'log_type' => 'application_log',
                'threshold' => 4,
                'window_seconds' => 60,
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            $existing = DB::table('rules')->where('rule_id', $rule['rule_id'])->first();

            if ($existing !== null) {
                DB::table('rules')
                    ->where('rule_id', $rule['rule_id'])
                    ->update([...$rule, 'updated_at' => now()]);

                continue;
            }

            DB::table('rules')->insert([
                ...$rule,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
