<?php

namespace App\Actions\Jetstream;

use App\Models\Team;
use App\Models\User;
use App\Services\SupabaseAuth;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Laravel\Jetstream\Contracts\DeletesUsers;

class DeleteUser implements DeletesUsers
{
    /**
     * Create a new action instance.
     */
    public function __construct(protected DeletesTeams $deletesTeams, protected SupabaseAuth $supabase)
    {
    }

    /**
     * Delete the given user.
     */
    public function delete(User $user): void
    {
        abort_if($user->is_platform_admin, 403, 'Platform administrator accounts cannot be deleted through the website.');

        DB::transaction(function () use ($user) {
            $this->deleteTeams($user);
            $user->deleteProfilePhoto();
            $user->tokens->each->delete();
            $user->delete();

            // Last, so a Supabase failure rolls back the local deletion.
            if (filled($user->supabase_id)) {
                $this->supabase->deleteUser($user->supabase_id);
            }
        });
    }

    /**
     * Delete the teams and team associations attached to the user.
     */
    protected function deleteTeams(User $user): void
    {
        $user->teams()->detach();

        $user->ownedTeams->each(function (Team $team) {
            $this->deletesTeams->delete($team);
        });
    }
}
