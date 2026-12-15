<?php

namespace App\Filament\Resources\Employees\Pages\Concerns;

use Filament\Actions\EditAction;
use Illuminate\Database\Eloquent\Model;

/** ของที่หน้าย่อยพนักงานทุกหน้าใช้ร่วมกัน: ชื่อหน้า = รหัส + ชื่อ, relation manager เฉพาะของหน้านั้น */
trait EmployeeSubPage
{
    public function getTitle(): string
    {
        return "{$this->record->employee_code} {$this->record->full_name}";
    }

    /** ทางลัดจากหน้าดูข้อมูลไปหน้าแก้ไขข้อมูลพนักงานคนนี้ (เห็นเฉพาะผู้มีสิทธิ์แก้) */
    protected function getHeaderActions(): array
    {
        return [EditAction::make()->label('แก้ไขข้อมูลพนักงาน')];
    }

    /** @return array<class-string> relation manager ของหน้านี้ (ก่อนกรองสิทธิ์) */
    protected function managers(): array
    {
        return [];
    }

    public function getRelationManagers(): array
    {
        return array_values(array_filter($this->managers(), fn (string $manager) => $manager::canViewForRecord($this->getRecord(), static::class)));
    }

    protected static function owns(array $parameters): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof Model && auth()->user()?->employee_id === $record->getKey();
    }
}
