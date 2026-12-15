<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Models\PdpaConsent;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** หน้าย่อย 1/6 — ข้อมูลพนักงาน (ข้อมูลส่วนตัว อ่านอย่างเดียว · ปุ่มแก้ไข + ออกรหัสผูก LINE อยู่หัวหน้า) */
class ViewEmployee extends ViewRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'ข้อมูลพนักงาน';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    public function form(Schema $schema): Schema
    {
        return $schema->components([EmployeeForm::personal()]);
    }

    /** ฝ่ายบุคคลเห็นสถานะ LINE + การรับทราบประกาศความเป็นส่วนตัว */
    public function getSubheading(): ?string
    {
        if (! $this->record->line_user_id) {
            return 'LINE: ยังไม่ผูกบัญชี';
        }
        $consent = PdpaConsent::current($this->record);

        return 'LINE: ผูกแล้ว · PDPA: '.($consent ? 'รับทราบประกาศแล้ว '.$consent->consented_at->format('d/m/Y H:i') : 'ยังไม่กดรับทราบ');
    }

    protected function getHeaderActions(): array
    {
        return [EditEmployee::lineLinkCodeAction(), EditEmployee::clearFaceAction(), EditAction::make()->label('แก้ไขข้อมูลพนักงาน')];
    }
}
