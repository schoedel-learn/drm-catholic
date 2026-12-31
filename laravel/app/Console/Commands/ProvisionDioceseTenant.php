<?php

namespace App\Console\Commands;

use App\Models\EntityType;
use App\Models\Jurisdiction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProvisionDioceseTenant extends Command
{
    protected $signature = 'tenant:provision
                            {--jurisdiction= : Jurisdiction UUID or exact name}
                            {--email= : Admin user email}
                            {--name= : Admin user display name}
                            {--password= : Optional initial password (random generated if omitted)}';

    protected $description = 'Provision a distinct diocesan tenant team bound to a jurisdiction with default entity types';

    public function handle(): int
    {
        $jurisdictionInput = trim((string) $this->option('jurisdiction'));
        $email = trim((string) $this->option('email'));
        $name = trim((string) $this->option('name'));
        $password = (string) ($this->option('password') ?: Str::random(24));

        if ($jurisdictionInput === '' || $email === '') {
            $this->error('Both --jurisdiction and --email are required.');

            return self::FAILURE;
        }

        $jurisdiction = Jurisdiction::query()
            ->where('id', $jurisdictionInput)
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($jurisdictionInput)])
            ->first();

        if (! $jurisdiction) {
            $this->error("Jurisdiction not found: {$jurisdictionInput}");

            return self::FAILURE;
        }

        $result = DB::transaction(function () use ($jurisdiction, $email, $name, $password) {
            $userCreated = false;
            $user = User::query()->where('email', $email)->first();

            if (! $user) {
                $user = User::forceCreate([
                    'name' => $name !== '' ? $name : $jurisdiction->name.' Admin',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ]);
                $userCreated = true;
            }

            $team = Team::query()
                ->where('jurisdiction_id', $jurisdiction->id)
                ->first();

            $teamCreated = false;
            if (! $team) {
                $team = Team::forceCreate([
                    'user_id' => $user->id,
                    'name' => $jurisdiction->name,
                    'personal_team' => false,
                    'jurisdiction_id' => $jurisdiction->id,
                ]);
                $teamCreated = true;
            } else {
                if ((int) $team->user_id !== (int) $user->id && ! $team->users()->where('user_id', $user->id)->exists()) {
                    $team->users()->attach($user, ['role' => 'admin']);
                }
            }

            if (! $user->current_team_id) {
                $user->forceFill(['current_team_id' => $team->id])->save();
            }

            EntityType::seedDefaults($jurisdiction);

            return [$user, $team, $userCreated, $teamCreated];
        });

        [$user, $team, $userCreated, $teamCreated] = $result;

        $this->info("Tenant provisioned for: {$jurisdiction->name} ({$jurisdiction->id})");
        $this->line('  Team: '.($teamCreated ? 'Created' : 'Existing')." #{$team->id} ({$team->name})");
        $this->line('  Admin: '.($userCreated ? 'Created' : 'Existing')." {$user->email}");
        $this->line('  Default Entity Types: verified/seeded');

        if ($userCreated && ! $this->option('password')) {
            $this->warn('  Note: A random initial password was generated. Use password reset or --password to set one.');
        }

        return self::SUCCESS;
    }
}
