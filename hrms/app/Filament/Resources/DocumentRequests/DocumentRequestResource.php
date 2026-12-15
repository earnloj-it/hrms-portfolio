<?php

namespace App\Filament\Resources\DocumentRequests;

use App\Filament\Resources\DocumentRequests\Pages\ListDocumentRequests;
use App\Models\DocumentRequest;
use App\Models\Employee;
use App\Models\HrNotification;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * คำขอเอกสารจาก LINE (ข้อกำหนด 9.5) — HR รับคำขอ / ปฏิเสธ (มีเหตุผล) / บันทึกว่าส่งเอกสารแล้ว
 * ระบบไม่ออกเอกสาร: HR ทำนอกระบบ ออฟฟิศส่งตัวจริง · ตัวเลขบนเมนู = คำขอใหม่ที่ยังไม่รับ (แจ้งเตือนในเว็บ)
 * เหตุผลที่ปฏิเสธส่งให้ผู้ยื่นคนเดียวทาง LINE · สิทธิ์เดียวกับแบบฟอร์มประวัติ (employee.update — ฝ่ายบุคคล)
 */
class DocumentRequestResource extends Resource
{
    protected static ?string $model = DocumentRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    // อยู่กลุ่มงานประจำวัน ไม่อยู่ใต้ "คำขอ OT-ใบลา" — ตัวเลขคำขอใหม่บนเมนูย่อยของกลุ่มนั้นไม่ขึ้นที่แถบข้าง HR จะไม่เห็น
    protected static string|UnitEnum|null $navigationGroup = 'งานประจำวัน';

    protected static ?string $modelLabel = 'คำขอเอกสาร';

    protected static ?string $pluralModelLabel = 'คำขอเอกสาร';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('employee.update');
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getEloquentQuery()->where('status', 'submitted')->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->label('เลขที่')->formatStateUsing(fn (DocumentRequest $record) => $record->number()),
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (DocumentRequest $record) => $record->employee?->full_name)
                    ->description(fn (DocumentRequest $record) => $record->employee?->employee_code.($record->employee?->department ? ' · '.$record->employee->department->name : '')),
                TextColumn::make('type')->label('เอกสาร')->formatStateUsing(fn (string $state) => DocumentRequest::TYPES[$state])
                    ->description(fn (DocumentRequest $record) => $record->copies.' ฉบับ · ภาษา'.DocumentRequest::LANGUAGES[$record->language]),
                TextColumn::make('purpose')->label('วัตถุประสงค์')->wrap()
                    ->formatStateUsing(fn (DocumentRequest $record) => DocumentRequest::PURPOSES[$record->purpose].($record->purpose_note ? ': '.$record->purpose_note : ''))
                    ->description(fn (DocumentRequest $record) => $record->agency ? 'ยื่นที่ '.$record->agency : null),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => DocumentRequest::STATUSES[$state])
                    ->color(fn (string $state) => ['submitted' => 'warning', 'accepted' => 'info', 'sent' => 'success', 'rejected' => 'danger'][$state] ?? 'gray')
                    ->description(fn (DocumentRequest $record) => $record->status === 'rejected' ? $record->reject_reason : null),
                TextColumn::make('created_at')->label('ยื่นเมื่อ')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('due')->label('กำหนดเสร็จ')->state(fn (DocumentRequest $record) => $record->dueDate()->format('d/m/Y'))
                    ->color(fn (DocumentRequest $record) => $record->overdue() ? 'danger' : null)
                    ->description(fn (DocumentRequest $record) => $record->overdue() ? 'เกินกำหนด' : null),
            ])
            ->filters([SelectFilter::make('status')->label('สถานะ')->options(DocumentRequest::STATUSES)])
            ->recordActions([
                Action::make('accept')->label('รับคำขอ')->icon(Heroicon::OutlinedInboxArrowDown)->color('info')
                    ->visible(fn (DocumentRequest $record) => $record->status === 'submitted')
                    ->requiresConfirmation()
                    ->action(fn (DocumentRequest $record) => self::move($record, 'accepted', 'รับคำขอแล้ว', 'ฝ่ายบุคคลกำลังจัดทำเอกสาร')),
                Action::make('sent')->label('ส่งเอกสารแล้ว')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                    ->visible(fn (DocumentRequest $record) => $record->status === 'accepted')
                    ->requiresConfirmation()
                    ->action(fn (DocumentRequest $record) => self::move($record, 'sent', 'ส่งเอกสารแล้ว', 'ส่งเอกสารตัวจริงไปที่หน่วยงานของคุณแล้ว')),
                Action::make('reject')->label('ปฏิเสธ')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (DocumentRequest $record) => in_array($record->status, DocumentRequest::OPEN, true))
                    ->schema([Textarea::make('reason')->label('เหตุผล (ส่งให้ผู้ยื่นคำขอเท่านั้น)')->required()->maxLength(255)])
                    ->action(fn (DocumentRequest $record, array $data) => self::move($record, 'rejected', 'ปฏิเสธคำขอ', 'เหตุผล: '.$data['reason'], ['reject_reason' => $data['reason']])),
            ])
            ->recordUrl(null);
    }

    private static function move(DocumentRequest $record, string $status, string $title, string $text, array $extra = []): void
    {
        $record->update(['status' => $status, 'handled_by' => auth()->id()] + $extra
            + (['accepted' => ['accepted_at' => now()], 'sent' => ['sent_at' => now()]][$status] ?? []));
        HrNotification::send($record->employee, 'DOC', "HR · {$title} ".DocumentRequest::TYPES[$record->type],
            "{$record->number()} — {$text}", ['ดูคำขอ' => '/liff/me/documents']);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('employee.department')
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    public static function getPages(): array
    {
        return ['index' => ListDocumentRequests::route('/')];
    }
}
