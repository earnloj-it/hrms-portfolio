<?php

namespace App\Filament\Support;

use App\Filament\Pages\PendingWork;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

/**
 * ปุ่ม อนุมัติ / ไม่อนุมัติ / ยกเลิก / แก้ไข สำหรับ model ที่ใช้ IsApprovable (ใบลา, OT, ปรับเวลา)
 * ขึ้นเฉพาะในหน้างานค้าง (PendingWork) — ตารางเดียวกันในหน้าทะเบียนจึงอ่านได้อย่างเดียว
 */
class ApprovalActions
{
    /** @param Closure(Model): void $afterChange เรียกหลังสถานะเปลี่ยน (เช่น คำนวณสรุปเวลาใหม่) */
    public static function make(Closure $afterChange): array
    {
        $here = fn ($livewire) => $livewire instanceof PendingWork;

        return [
            Action::make('approve')->label('อนุมัติ')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Model $record, $livewire) => $here($livewire) && $record->canBeDecidedBy(auth()->user()))
                ->requiresConfirmation()
                ->action(function (Model $record) use ($afterChange) {
                    abort_unless($record->canBeDecidedBy(auth()->user()), 403);
                    $record->decide(auth()->user(), true);
                    $afterChange($record);
                    Notification::make()->title($record->isPending() ? 'อนุมัติลำดับ 1 แล้ว · รอลำดับ 2' : 'อนุมัติแล้ว')->success()->send();
                }),

            Action::make('reject')->label('ไม่อนุมัติ')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Model $record, $livewire) => $here($livewire) && $record->canBeDecidedBy(auth()->user()))
                ->schema([Textarea::make('note')->label('เหตุผล')->required()->maxLength(255)])
                ->action(function (Model $record, array $data) use ($afterChange) {
                    abort_unless($record->canBeDecidedBy(auth()->user()), 403);
                    $record->decide(auth()->user(), false, $data['note']);
                    $afterChange($record);
                    Notification::make()->title('บันทึกไม่อนุมัติแล้ว')->success()->send();
                }),

            Action::make('cancel')->label('ยกเลิก')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Model $record, $livewire) => $here($livewire) && $record->canBeCancelledBy(auth()->user()))
                ->requiresConfirmation()
                ->action(function (Model $record) use ($afterChange) {
                    abort_unless($record->canBeCancelledBy(auth()->user()), 403);
                    $record->cancel(auth()->user());
                    $afterChange($record);
                    Notification::make()->title('ยกเลิกแล้ว')->success()->send();
                }),

            Action::make('edit')->label('แก้ไข')->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn (Model $record, $livewire) => $here($livewire) && auth()->user()->can('update', $record))
                ->url(fn (Model $record) => Filament::getModelResource($record)::getUrl('edit', ['record' => $record])),
        ];
    }
}
