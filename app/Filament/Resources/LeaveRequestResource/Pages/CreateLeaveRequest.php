<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use App\Models\Employee;
use App\Services\HrService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateLeaveRequest extends CreateRecord
{
    protected static string $resource = LeaveRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        $employee = Employee::query()->findOrFail($data['employee_id']);
        if ((int) $employee->user_id !== (int) $user->id && ! $user->can('hr.manage')) {
            throw ValidationException::withMessages(['data.employee_id' => 'Vous ne pouvez demander une absence que pour vous-même.']);
        }
        try {
            return app(HrService::class)->requestLeave($employee, $data, $user);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all());
        }
    }

    protected function getRedirectUrl(): string
    {
        return LeaveRequestResource::getUrl('index');
    }
}
