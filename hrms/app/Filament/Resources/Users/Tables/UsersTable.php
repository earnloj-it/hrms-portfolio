<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Services\AccountIssuer;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('ชื่อ')->searchable()->sortable(),
                TextColumn::make('email')->label('ชื่อเข้าระบบ')->searchable()->formatStateUsing(fn (User $record) => $record->login_name)->copyable(),
                TextColumn::make('employee.employee_code')->label('รหัสพนักงาน')->placeholder('—')->searchable(),
                TextColumn::make('roles.label')->label('บทบาท')->badge(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
                IconColumn::make('must_change_password')->label('รอเปลี่ยนรหัส')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('roles')->label('บทบาท')->relationship('roles', 'label'),
            ])
            ->recordActions([
                Action::make('resetPassword')->label('รีเซ็ตรหัสผ่าน')->icon('heroicon-o-key')->color('warning')
                    ->visible(fn (User $record) => auth()->user()->can('update', $record) && ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription('ระบบจะสุ่มรหัสผ่านชั่วคราวใหม่ แสดงให้เห็นครั้งเดียว และบังคับให้เจ้าของบัญชีตั้งรหัสใหม่เมื่อเข้าครั้งถัดไป')
                    ->action(function (User $record) {
                        abort_unless(auth()->user()->can('update', $record), 403);
                        $password = app(AccountIssuer::class)->reset($record);
                        Notification::make()->title("รหัสผ่านชั่วคราวของ {$record->login_name}")
                            ->body("{$password} — จดแล้วแจ้งเจ้าของบัญชี (ข้อความนี้แสดงครั้งเดียว)")
                            ->warning()->persistent()->send();
                    }),
                EditAction::make(),
            ]);
    }
}
