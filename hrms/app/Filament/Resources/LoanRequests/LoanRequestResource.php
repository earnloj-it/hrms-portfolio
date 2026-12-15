<?php

namespace App\Filament\Resources\LoanRequests;

use App\Filament\Clusters\Requests;
use App\Filament\Resources\LoanRequests\Pages\ListLoanRequests;
use App\Models\Employee;
use App\Models\LoanGuarantor;
use App\Models\LoanRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * คำขอกู้เงินสวัสดิการที่ยื่นจาก LINE (ข้อกำหนด 19) — อ่านอย่างเดียว
 * วัตถุประสงค์อาจมีข้อมูลสุขภาพ (PDPA ม.26) จึงแสดงเฉพาะผู้มีสิทธิ์แก้ข้อมูลพนักงาน (ฝ่ายบุคคล) · หัวหน้าเห็นประเภท จำนวน งวด
 */
class LoanRequestResource extends Resource
{
    protected static ?string $model = LoanRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Requests::class;

    protected static ?string $modelLabel = 'คำขอกู้สวัสดิการ';

    protected static ?string $pluralModelLabel = 'คำขอกู้สวัสดิการ';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('ผู้กู้')
                    ->formatStateUsing(fn (LoanRequest $record) => $record->employee?->full_name)
                    ->description(fn (LoanRequest $record) => $record->employee?->employee_code),
                TextColumn::make('type')->label('ประเภท')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state.' '.LoanRequest::TYPES[$state]),
                TextColumn::make('amount')->label('จำนวนเงิน')->numeric(0)->suffix(' บาท'),
                TextColumn::make('installments')->label('งวด'),
                TextColumn::make('guarantors')->label('ผู้ค้ำประกัน')->listWithLineBreaks()
                    ->state(fn (LoanRequest $record) => $record->guarantors->map(fn (LoanGuarantor $g) => $g->employee?->full_name.' · '.LoanGuarantor::STATUSES[$g->status])->all()),
                TextColumn::make('purpose')->label('วัตถุประสงค์')->wrap()->limit(80)
                    ->visible(fn () => auth()->user()->can('employee.update')),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => LoanRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['guarantors' => 'warning', 'pending' => 'info'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('ยื่นเมื่อ')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('สถานะ')->options(LoanRequest::STATUSES)])
            ->recordUrl(null);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['employee', 'guarantors.employee'])
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    public static function getPages(): array
    {
        return ['index' => ListLoanRequests::route('/')];
    }
}
