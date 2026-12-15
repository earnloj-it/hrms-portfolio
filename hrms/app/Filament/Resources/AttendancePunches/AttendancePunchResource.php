<?php

namespace App\Filament\Resources\AttendancePunches;

use App\Filament\Resources\AttendancePunches\Pages\ListAttendancePunches;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Support\DataScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** ข้อมูลสแกนดิบ — อ่านอย่างเดียว (ห้ามแก้/ลบ: เป็นหลักฐานต้นทาง) */
class AttendancePunchResource extends Resource
{
    protected static ?string $model = AttendancePunch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: เวลาและการลา';

    protected static ?string $navigationLabel = 'ข้อมูลสแกนดิบ';

    protected static ?string $modelLabel = 'การสแกน';

    protected static ?string $pluralModelLabel = 'การสแกน (ข้อมูลดิบ)';

    protected static ?int $navigationSort = 5;

    public static function getPages(): array
    {
        return [
            'index' => ListAttendancePunches::route('/'),
        ];
    }

    // เห็นเฉพาะการสแกนของพนักงานในขอบเขตข้อมูล — PIN ที่ยังไม่ผูกพนักงานเห็นได้เฉพาะ scope ทั้งบริษัท
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('employee');
        $user = auth()->user();

        if ($user->dataScope() === DataScope::ALL) {
            return $query;
        }

        return $query->whereIn('pin', Employee::withTrashed()->visibleTo($user)->whereNotNull('scan_pin')->select('scan_pin'));
    }
}
