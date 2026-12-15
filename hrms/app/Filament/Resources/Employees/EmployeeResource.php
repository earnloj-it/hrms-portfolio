<?php

namespace App\Filament\Resources\Employees;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\EmployeeJob;
use App\Filament\Resources\Employees\Pages\EmployeeLeave;
use App\Filament\Resources\Employees\Pages\EmployeePay;
use App\Filament\Resources\Employees\Pages\EmployeeTime;
use App\Filament\Resources\Employees\Pages\EmployeeWarnings;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Filament\Resources\Employees\Widgets\EmployeeLeaveStats;
use App\Filament\Support\EditMode;
use App\Models\Employee;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: พนักงาน';

    protected static ?string $navigationLabel = 'พนักงานรายบุคคล';

    protected static ?string $modelLabel = 'พนักงาน';

    protected static ?string $pluralModelLabel = 'พนักงาน';

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function form(Schema $schema): Schema
    {
        return EmployeeForm::configure($schema);
    }

    /** 2 เมนู: "พนักงานรายบุคคล" (ดูอย่างเดียว) และ "ข้อมูลพนักงาน (แก้ไข)" — รายชื่อเดียวกันในโหมดแก้ไข คลิกแล้วเข้าหน้าแก้ไข */
    public static function getNavigationItems(): array
    {
        return EditMode::navigation(parent::getNavigationItems(), static::getRouteBaseName().'.*',
            NavigationItem::make('ข้อมูลพนักงาน (แก้ไข)')->group('แก้ไขข้อมูล')->icon(Heroicon::OutlinedPencilSquare)->sort(1)
                ->url(static::getUrl('index', ['edit' => 1]))
                ->visible(fn () => auth()->user()->can('employee.update') || auth()->user()->can('employee.create')));
    }

    /** หน้าย่อยของพนักงาน 1 คน — แท็บด้านบน */
    public static function getRecordSubNavigation(Page $page): array
    {
        $items = array_values($page->generateNavigationItems([
            ViewEmployee::class, EmployeeJob::class, EmployeeLeave::class, EmployeeTime::class, EmployeeWarnings::class, EmployeePay::class,
        ]));
        // หน้าแก้ไข: 2 แท็บแรกอยู่ในฟอร์มแก้ไขเดียวกัน — ไม่พาออกไปหน้าดูอย่างเดียว (เคยทำให้เข้าใจว่าแก้ตำแหน่งงานไม่ได้)
        if ($page instanceof EditEmployee) {
            $edit = static::getUrl('edit', ['record' => $page->getRecord()]);
            $items[0]->url($edit)->isActiveWhen(fn () => true);
            $items[1]->url($edit.'#job');
        }

        return $items;
    }

    public static function getWidgets(): array
    {
        return [EmployeeLeaveStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'view' => ViewEmployee::route('/{record}'),
            'job' => EmployeeJob::route('/{record}/job'),
            'leave' => EmployeeLeave::route('/{record}/leave'),
            'time' => EmployeeTime::route('/{record}/time'),
            'warnings' => EmployeeWarnings::route('/{record}/warnings'),
            'pay' => EmployeePay::route('/{record}/pay'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }

    // ทุก query ของ resource ถูกจำกัดด้วยขอบเขตข้อมูลของผู้ใช้ (role.data_scope + user_scopes)
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
