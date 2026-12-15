<?php

namespace App\Filament\Resources\LeaveRequests\Schemas;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class LeaveRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('ใบลา')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        // พนักงานทั่วไปยื่นได้เฉพาะของตัวเอง — HR (leave.manage) คีย์แทนคนในขอบเขตข้อมูลได้
                        Select::make('employee_id')->label('พนักงาน')
                            ->relationship('employee', 'first_name', fn (Builder $query) => $query->visibleTo(auth()->user())->where('status', '!=', 'resigned'))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->default(fn () => auth()->user()->employee_id)
                            ->disabled(fn () => ! auth()->user()->can('leave.manage'))
                            ->dehydrated()
                            ->required()->live(),
                        Select::make('leave_type_id')->label('ประเภทการลา')
                            ->options(fn () => LeaveType::where('is_active', true)->orderBy('code')->pluck('name', 'id'))
                            ->required()->live()
                            ->helperText(fn (Get $get) => self::balanceText($get)),
                        Select::make('day_part')->label('ช่วง')->options(Arr::except(LeaveRequest::DAY_PARTS, 'hour'))->default('full')->required()->live(),
                        DatePicker::make('start_date')->label('ตั้งแต่วันที่')->native(false)->displayFormat('d/m/Y')->required()->live(),
                        DatePicker::make('end_date')->label('ถึงวันที่')->native(false)->displayFormat('d/m/Y')->required()->live()
                            ->afterOrEqual('start_date')
                            ->helperText(fn (Get $get) => self::daysText($get)),
                        FileUpload::make('attachment_path')->label('เอกสารแนบ (ใบรับรองแพทย์ ฯลฯ)')
                            ->disk('local')->directory('leave-attachments')->maxSize(4096)
                            ->acceptedFileTypes(['image/*', 'application/pdf'])
                            ->required(fn (Get $get) => (bool) LeaveType::find($get('leave_type_id'))?->requires_attachment),
                        Textarea::make('reason')->label('เหตุผล')->rows(2)->maxLength(1000)->columnSpanFull(),
                        Toggle::make('exclude_from_bonus')->label('ไม่นับในเกณฑ์หักโบนัส')
                            ->helperText('ป่วยจากการทำงาน / ผ่าตัดจำเป็น / มีเหตุจำเป็นอันสมควร (HR.009.01-2569 ข้อ 3)')
                            ->visible(fn () => auth()->user()->can('leave.manage'))->columnSpanFull(),
                    ]),
            ]);
    }

    private static function balanceText(Get $get): ?string
    {
        $employee = Employee::find($get('employee_id'));
        $type = LeaveType::find($get('leave_type_id'));
        if (! $employee || ! $type) {
            return null;
        }

        $year = $get('start_date') ? CarbonImmutable::parse($get('start_date'))->year : now()->year;
        $balance = app(LeaveService::class)->balance($employee, $type, $year);

        return $balance['entitlement'] === null
            ? 'ไม่จำกัดโควตา'.($type->is_paid ? '' : ' (ไม่ได้รับค่าจ้าง)')
            : "สิทธิ์ {$balance['entitlement']} วัน · ใช้แล้ว {$balance['used']} · รออนุมัติ {$balance['pending']} · คงเหลือ {$balance['remaining']}";
    }

    private static function daysText(Get $get): ?string
    {
        $employee = Employee::find($get('employee_id'));
        if (! $employee || ! $get('start_date') || ! $get('end_date')) {
            return null;
        }

        $type = LeaveType::find($get('leave_type_id'));
        $days = app(LeaveService::class)->countDays($employee, CarbonImmutable::parse($get('start_date')), CarbonImmutable::parse($get('end_date')), $get('day_part') ?? 'full', $type);

        return $type?->count_calendar_days ? "นับเป็น {$days} วัน (นับรวมวันหยุด)" : "นับเป็น {$days} วันทำงาน (ไม่รวมวันหยุด)";
    }
}
