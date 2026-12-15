<?php

namespace App\Filament\Resources\AttendanceDays;

use App\Filament\Clusters\DailyTime;
use App\Filament\Resources\AttendanceDays\Pages\ListAttendanceDays;
use App\Filament\Resources\AttendanceDays\Tables\AttendanceDaysTable;
use App\Models\AttendanceDay;
use App\Models\Employee;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** สรุปเวลารายวัน — ผลจาก AttendanceProcessor (อ่านอย่างเดียว; การแก้เวลาจะมาในโมดูลคำขอปรับเวลา) */
class AttendanceDayResource extends Resource
{
    protected static ?string $model = AttendanceDay::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $cluster = DailyTime::class;

    protected static ?string $modelLabel = 'สรุปเวลารายวัน';

    protected static ?string $pluralModelLabel = 'สรุปเวลารายวัน';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return AttendanceDaysTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceDays::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['employee.department', 'shift', 'leaveType'])
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }
}
