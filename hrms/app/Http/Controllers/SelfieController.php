<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Employee;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** รูป selfie ตอนลงเวลา เก็บใน private disk — เปิดดูได้เฉพาะเจ้าของ หรือผู้มีสิทธิ์ checkin.manage ที่พนักงานอยู่ในขอบเขตข้อมูล */
class SelfieController
{
    public function __invoke(AttendancePunch $punch): StreamedResponse
    {
        $user = auth()->user();
        $employee = Employee::withTrashed()->where('scan_pin', $punch->pin)->first();

        $isOwner = $employee && $user->employee_id === $employee->id;
        $isReviewer = $employee && $user->can('checkin.manage')
            && Employee::withTrashed()->visibleTo($user)->whereKey($employee->id)->exists();

        abort_unless($isOwner || $isReviewer, 403);
        abort_unless($punch->selfie_path && Storage::disk('local')->exists($punch->selfie_path), 404);

        if (! $isOwner) {
            activity()->causedBy($user)->performedOn($punch)->log('เปิดดูรูป selfie ลงเวลา');
        }

        return Storage::disk('local')->response($punch->selfie_path, null, ['Cache-Control' => 'private, no-store']);
    }
}
