<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Enums\Role;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditStaff extends EditRecord
{
    protected static string $resource = StaffResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $selectedRole = $data['role'] ?? null;
        $role = $selectedRole instanceof Role ? $selectedRole : (is_string($selectedRole) ? Role::tryFrom($selectedRole) : null);
        unset($data['role']);

        if (! $record instanceof User || ! auth()->user()?->isAdmin() || $record->is(auth()->user()) || $role === null) {
            return parent::handleRecordUpdate($record, $data);
        }

        $previous = $record->role;

        return DB::transaction(function () use ($record, $data, $previous, $role): Model {
            $record->role = $role;
            $updated = parent::handleRecordUpdate($record, $data);

            if ($role !== $previous) {
                AuditLog::record('staff.role_changed', $record, ['from' => $previous->value, 'to' => $role->value]);
            }

            return $updated;
        });
    }
}
