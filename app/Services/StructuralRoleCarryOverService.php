<?php

namespace App\Services;

use App\Models\PtkKeluar;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StructuralRoleCarryOverService
{
    public const STRUCTURAL_ROLES = ['waka', 'kaprog', 'internal'];

    /**
     * Carry over manual structural roles (waka, kaprog, internal) from the latest
     * prior semester at most once per target semester so manual revocations persist.
     */
    public function carryOverIfNeeded(Semester $targetSemester, ?string $sekolahId = null): int
    {
        if (empty($targetSemester->semester_id) || empty($targetSemester->nama)) {
            return 0;
        }

        $markerKey = 'structural_roles_carried_' . $targetSemester->semester_id;

        $alreadyCarried = Setting::where('key', $markerKey)
            ->when($sekolahId, fn ($q) => $q->where('sekolah_id', $sekolahId))
            ->exists();

        if ($alreadyCarried) {
            return 0;
        }

        $targetTeam = Team::firstOrCreate(
            ['name' => $targetSemester->nama],
            [
                'display_name' => $targetSemester->nama,
                'description' => $targetSemester->nama,
            ]
        );

        $roleIds = Role::whereIn('name', self::STRUCTURAL_ROLES)
            ->pluck('name', 'id');

        $assigned = 0;

        if ($roleIds->isNotEmpty()) {
            $priorSemesters = Semester::where('semester_id', '<', $targetSemester->semester_id)
                ->orderByDesc('semester_id')
                ->get(['semester_id', 'nama']);

            $sourceRows = collect();
            foreach ($priorSemesters as $prior) {
                $priorTeam = Team::where('name', $prior->nama)->first();
                if (! $priorTeam) {
                    continue;
                }

                $rows = DB::table('role_user')
                    ->join('users', 'users.user_id', '=', 'role_user.user_id')
                    ->where('role_user.team_id', $priorTeam->id)
                    ->whereIn('role_user.role_id', $roleIds->keys()->all())
                    ->when($sekolahId, fn ($q) => $q->where('users.sekolah_id', $sekolahId))
                    ->get(['role_user.user_id', 'role_user.role_id']);

                if ($rows->isNotEmpty()) {
                    $sourceRows = $rows;
                    break;
                }
            }

            if ($sourceRows->isNotEmpty()) {
                $users = User::whereIn('user_id', $sourceRows->pluck('user_id')->unique()->all())
                    ->get()
                    ->keyBy('user_id');

                $guruIds = $users->pluck('guru_id')->filter()->unique()->all();
                $keluarGuruIds = empty($guruIds)
                    ? []
                    : PtkKeluar::where('semester_id', $targetSemester->semester_id)
                        ->whereIn('guru_id', $guruIds)
                        ->pluck('guru_id')
                        ->all();

                foreach ($sourceRows as $row) {
                    $user = $users->get($row->user_id);
                    $roleName = $roleIds->get($row->role_id);

                    if (! $user || ! $roleName) {
                        continue;
                    }

                    if ($user->guru_id && in_array($user->guru_id, $keluarGuruIds, true)) {
                        continue;
                    }

                    if (! $user->hasRole($roleName, $targetTeam->name)) {
                        $user->addRole($roleName, $targetTeam);
                        $assigned++;
                    }
                }
            }
        }

        Setting::updateOrCreate(
            [
                'key' => $markerKey,
                'sekolah_id' => $sekolahId,
                'semester_id' => $targetSemester->semester_id,
            ],
            [
                'value' => now()->toDateTimeString(),
            ]
        );

        return $assigned;
    }
}
