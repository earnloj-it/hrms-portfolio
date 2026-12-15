<?php

namespace App\Filament\Resources\EmployeeForms;

use App\Filament\Clusters\Requests;
use App\Filament\Resources\EmployeeForms\Pages\ListEmployeeForms;
use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * แบบฟอร์มประวัติ (3.7) และข้อมูลลดหย่อนภาษี (17) ที่พนักงานส่งจาก LINE — HR ตรวจกับหลักฐานแล้วกด "ตรวจแล้ว" หรือส่งกลับพร้อมเหตุผล
 * ประวัติ = ผู้แก้ข้อมูลพนักงานได้ · ภาษี = ผู้ดูเงินเดือนได้ (R4 งานภาษี R5 R7 ข้อ 17.4) — หัวหน้างานไม่เห็น
 * เลขประจำตัวประชาชนแสดงแบบปิดบางส่วนเว้นแต่มีสิทธิ์ดูข้อมูลอ่อนไหว · การเปิดดูบันทึกใน audit log
 */
class EmployeeFormResource extends Resource
{
    protected static ?string $model = EmployeeForm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $cluster = Requests::class;

    protected static ?string $modelLabel = 'ประวัติ / ลดหย่อนภาษีจาก LINE';

    protected static ?string $pluralModelLabel = 'ประวัติ / ลดหย่อนภาษีจาก LINE';

    protected static ?int $navigationSort = 10;

    /** @return list<string> แบบฟอร์มที่ผู้ใช้นี้ตรวจได้ */
    private static function forms(?User $user): array
    {
        return array_keys(array_filter(['profile' => $user?->can('employee.update'), 'tax' => $user?->can('salary.view')]));
    }

    public static function canViewAny(): bool
    {
        return self::forms(auth()->user()) !== [];
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getEloquentQuery()->where('status', 'submitted')->count() ?: null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (EmployeeForm $record) => $record->employee?->full_name)
                    ->description(fn (EmployeeForm $record) => $record->employee?->employee_code),
                TextColumn::make('form')->label('แบบฟอร์ม')->badge()->color('gray')
                    ->formatStateUsing(fn (EmployeeForm $record) => EmployeeForm::FORM_LABELS[$record->form].($record->year ? ' '.($record->year + 543) : '')),
                TextColumn::make('section')->label('หมวด')->formatStateUsing(fn (EmployeeForm $record) => $record->definition()['label'])
                    ->description(fn (EmployeeForm $record) => $record->verified_data && $record->status !== 'verified' ? 'ขอแก้ไขข้อมูลที่ตรวจแล้ว' : null),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => EmployeeForm::STATUSES[$state])
                    ->color(fn (string $state) => ['submitted' => 'warning', 'returned' => 'danger', 'verified' => 'success'][$state] ?? 'gray')
                    ->description(fn (EmployeeForm $record) => $record->status === 'returned' ? $record->note : null),
                TextColumn::make('submitted_at')->label('ส่งเมื่อ')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('confirmed_at')->label('พนักงานยืนยันล่าสุด')->date('d/m/Y')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('สถานะ')->options(EmployeeForm::STATUSES)->default('submitted'),
                SelectFilter::make('form')->label('แบบฟอร์ม')->options(EmployeeForm::FORM_LABELS),
            ])
            ->recordActions([
                Action::make('show')->label('ดูข้อมูล')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('ปิด')
                    ->modalHeading(fn (EmployeeForm $record) => $record->employee?->full_name.' · '.$record->definition()['label'])
                    ->mountUsing(fn (EmployeeForm $record) => activity()->performedOn($record)->causedBy(auth()->user())->log('เปิดดูข้อมูล'))
                    ->modalContent(fn (EmployeeForm $record) => self::render($record)),
                Action::make('attachment')->label('หลักฐาน')->icon(Heroicon::OutlinedPaperClip)->color('gray')
                    ->visible(fn (EmployeeForm $record) => (bool) $record->attachment_path)
                    ->action(fn (EmployeeForm $record) => Storage::disk('local')->download($record->attachment_path)),
                Action::make('verify')->label('ตรวจแล้ว')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (EmployeeForm $record) => $record->status === 'submitted')
                    ->requiresConfirmation()
                    ->modalDescription(fn (EmployeeForm $record) => $record->form === 'profile' && in_array($record->section, ['personal', 'address'], true)
                        ? 'ข้อมูลหมวดนี้จะเขียนทับทะเบียนพนักงาน' : null)
                    ->action(function (EmployeeForm $record) {
                        $record->verify(auth()->user());
                        Notification::make()->title('บันทึกว่าตรวจแล้ว')->success()->send();
                    }),
                Action::make('return')->label('ส่งกลับให้แก้')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                    ->visible(fn (EmployeeForm $record) => $record->status === 'submitted')
                    ->schema([Textarea::make('note')->label('เหตุผล')->required()->maxLength(255)])
                    ->action(fn (EmployeeForm $record, array $data) => $record->update(['status' => 'returned', 'note' => $data['note']])),
            ])
            ->recordUrl(null);
    }

    /** คำขอแก้ไขข้อมูลที่ตรวจแล้ว: ช่องที่เปลี่ยนแสดงค่าเดิมขีดฆ่า → ค่าใหม่ */
    private static function render(EmployeeForm $record): HtmlString
    {
        $fields = $record->definition()['fields'];
        $mask = ! auth()->user()->can('employee.view_sensitive');
        $show = function (string $name, string $value) use ($fields, $mask): string {
            $value = (is_array($fields[$name]) ? $fields[$name][1][$value] ?? null : null) ?? $value;
            if ($mask && $name === 'national_id' && mb_strlen($value) > 4) {
                $value = str_repeat('x', mb_strlen($value) - 4).mb_substr($value, -4);
            }

            return e($value === '' ? '—' : $value);
        };
        $new = $record->data ?? [];
        $old = $record->status === 'verified' ? null : $record->verified_data;
        // shortcut: เทียบแถวตามลำดับ — พนักงานสลับลำดับแถวจะขึ้นว่าเปลี่ยนทุกช่อง, ถ้าพบบ่อยค่อยจับคู่ด้วยชื่อ
        $html = collect(range(0, max(count($new), count($old ?? []), 1) - 1))->map(fn (int $i) => '<dl style="margin-bottom:12px">'.collect($fields)->map(function ($field, string $name) use ($new, $old, $i, $show) {
            [$now, $was] = [$new[$i][$name] ?? '', $old[$i][$name] ?? ''];
            if ($now === '' && $was === '') {
                return '';
            }
            $value = $old !== null && $now !== $was
                ? '<span style="background:#fef3c7;padding:0 4px"><del style="color:#6b7280">'.$show($name, $was).'</del> → '.$show($name, $now).'</span>'
                : $show($name, $now);

            return '<dt style="color:#6b7280;font-size:.85em">'.e(is_array($field) ? $field[0] : $field).'</dt><dd style="margin:0 0 6px">'.$value.'</dd>';
        })->implode('').'</dl>')->implode('');
        $head = $old !== null ? '<p style="margin-bottom:12px"><strong>คำขอแก้ไขข้อมูลที่ตรวจแล้ว</strong> — ช่องที่เปลี่ยนแสดงค่าเดิมขีดฆ่า</p>' : '';
        $past = collect($record->history)->map(fn (array $row) => '<p style="color:#6b7280">คู่สมรสเดิม: '.e($row['name'] ?? '—').' (ถึง '.e($row['until']).')</p>')->implode('');

        return new HtmlString($head.($html ?: '<p>ไม่มีข้อมูล</p>').$past);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('employee')
            ->whereIn('form', self::forms(auth()->user()))
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    public static function getPages(): array
    {
        return ['index' => ListEmployeeForms::route('/')];
    }
}
