<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Models\EmployeeFace;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Services\AccountIssuer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // บัญชีเว็บของพนักงานปิดอยู่ตามค่าเริ่มต้น (พนักงานใช้ผ่าน LINE LIFF) — ปุ่มนี้ขึ้นเมื่อเปิด hr.employee_web_accounts เท่านั้น
            Action::make('issueAccount')->label('ออกบัญชี')->icon('heroicon-o-user-plus')->color('gray')
                ->visible(fn () => config('hr.employee_web_accounts') && auth()->user()->can('user.create') && $this->record->status !== 'resigned' && ! $this->record->user)
                ->requiresConfirmation()
                ->modalDescription('สร้างบัญชีเข้าระบบด้วยรหัสพนักงาน พร้อมรหัสผ่านชั่วคราว (บังคับเปลี่ยนเมื่อเข้าครั้งแรก)')
                ->action(function () {
                    abort_unless(config('hr.employee_web_accounts') && auth()->user()->can('user.create'), 403);
                    $result = app(AccountIssuer::class)->issue($this->record);
                    if (! $result) {
                        Notification::make()->title('พนักงานคนนี้มีบัญชีอยู่แล้ว')->warning()->send();

                        return;
                    }
                    Notification::make()->title("บัญชีของ {$this->record->full_name}")
                        ->body("เข้าระบบด้วย: {$this->record->employee_code} · รหัสผ่านชั่วคราว: {$result['password']} (แสดงครั้งเดียว)")
                        ->success()->persistent()->send();
                }),
            self::lineLinkCodeAction(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /** ออกรหัสผูก LINE — ใช้ทั้งหน้าดูข้อมูล (หน้าที่เปิดจากรายชื่อ) และหน้าแก้ไข */
    public static function lineLinkCodeAction(): Action
    {
        return Action::make('lineLinkCode')->label('ออกรหัสผูก LINE')->icon('heroicon-o-link')->color('gray')
            ->visible(fn ($record) => auth()->user()->can('employee.update') && $record->canUseLiff())
            ->requiresConfirmation()
            ->modalDescription(fn ($record) => ($record->line_user_id ? 'ผูกบัญชี LINE แล้วเมื่อ '.$record->line_linked_at->format('d/m/Y').' — ผูกใหม่จะแทนบัญชีเดิม · ' : '')
                .'รหัสใช้ได้ครั้งเดียวภายใน 7 วัน และรหัสที่ออกก่อนหน้านี้จะใช้ไม่ได้')
            ->action(function ($record) {
                abort_unless(auth()->user()->can('employee.update') && $record->canUseLiff(), 403);
                Notification::make()->title("รหัสผูก LINE ของ {$record->full_name}")
                    ->body("รหัสพนักงาน: {$record->employee_code} · รหัสยืนยัน: {$record->issueLineLinkCode()} (แสดงครั้งเดียว ใช้ได้ 7 วัน)")
                    ->success()->persistent()->send();
            });
    }

    /** ล้างแม่แบบใบหน้า: พนักงานถอนความยินยอม หรือขอบันทึกใหม่ (พนักงานบันทึกทับเองไม่ได้ — กันบันทึกหน้าคนอื่นแทน) */
    public static function clearFaceAction(): Action
    {
        return Action::make('clearFace')->label('ล้างข้อมูลใบหน้า')->icon('heroicon-o-face-frown')->color('gray')
            ->visible(fn ($record) => auth()->user()->can('employee.update') && EmployeeFace::where('employee_id', $record->id)->exists())
            ->requiresConfirmation()
            ->modalDescription('ลบข้อมูลใบหน้าที่ใช้ลงเวลาสำรอง พนักงานต้องบันทึกใบหน้าใหม่ก่อนจึงจะลงเวลาสำรองได้อีก')
            ->action(function ($record) {
                abort_unless(auth()->user()->can('employee.update'), 403);
                EmployeeFace::where('employee_id', $record->id)->get()->each->delete();   // ผ่าน model เพื่อลบภาพด้วย
                activity()->causedBy(auth()->user())->performedOn($record)->log('ล้างข้อมูลใบหน้าลงเวลา');
                Notification::make()->title("ล้างข้อมูลใบหน้าของ {$record->full_name} แล้ว")->success()->send();
            });
    }
}
