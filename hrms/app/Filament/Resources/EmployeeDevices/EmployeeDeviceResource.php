<?php

namespace App\Filament\Resources\EmployeeDevices;

use App\Filament\Clusters\Scanners;
use App\Filament\Resources\EmployeeDevices\Pages\ListEmployeeDevices;
use App\Filament\Resources\EmployeeDevices\Tables\EmployeeDevicesTable;
use App\Models\Employee;
use App\Models\EmployeeDevice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** มือถือที่พนักงานใช้ลงเวลา GPS — เครื่องลงทะเบียนเองเมื่อเปิดหน้าลงเวลา; HR อนุมัติเมื่อเปลี่ยนเครื่อง */
class EmployeeDeviceResource extends Resource
{
    protected static ?string $model = EmployeeDevice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $cluster = Scanners::class;

    protected static ?string $modelLabel = 'อุปกรณ์ลงเวลา';

    protected static ?string $pluralModelLabel = 'อุปกรณ์ลงเวลา (มือถือพนักงาน)';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return EmployeeDevicesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee')
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    // ตัวเลขบนเมนู = เครื่องใหม่ที่รออนุมัติ
    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', 'pending')->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeDevices::route('/'),
        ];
    }
}
