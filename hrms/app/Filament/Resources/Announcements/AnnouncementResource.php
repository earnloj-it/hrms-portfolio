<?php

namespace App\Filament\Resources\Announcements;

use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Models\Announcement;
use App\Models\Employee;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** ข่าวสาร/ประกาศ — ฝ่ายบุคคลลงที่นี่ พนักงานอ่านและกดรับทราบในเมนู "ข่าวสาร" ของ LINE */
class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'งานประจำวัน';

    protected static ?string $modelLabel = 'ประกาศ';

    protected static ?string $pluralModelLabel = 'ข่าวสาร';

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('หัวข้อ')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('body')->label('เนื้อหา')->required()->rows(8)->maxLength(5000)->columnSpanFull(),
            FileUpload::make('attachment_path')->label('เอกสารแนบ (PDF หรือรูป)')
                ->disk('local')->directory('announcements')->maxSize(8192)
                ->acceptedFileTypes(['image/*', 'application/pdf'])->columnSpanFull(),
            DateTimePicker::make('published_at')->label('เผยแพร่เมื่อ')->native(false)->displayFormat('d/m/Y H:i')->seconds(false)
                ->helperText('เว้นว่าง = ฉบับร่าง พนักงานยังไม่เห็น'),
            DatePicker::make('expires_on')->label('แสดงถึงวันที่')->native(false)->displayFormat('d/m/Y')
                ->helperText('เว้นว่าง = ไม่มีวันหมดอายุ'),
            Toggle::make('requires_ack')->label('ต้องกดรับทราบ')->helperText('ระบบเก็บวันเวลาที่แต่ละคนกดรับทราบไว้เป็นหลักฐาน'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $staff = fn () => Employee::where('status', '!=', 'resigned')->whereNotNull('line_user_id')->count();

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('หัวข้อ')->searchable()->wrap(),
                TextColumn::make('published_at')->label('เผยแพร่')->dateTime('d/m/Y H:i')->placeholder('ฉบับร่าง')->sortable(),
                TextColumn::make('expires_on')->label('แสดงถึง')->date('d/m/Y')->placeholder('—'),
                IconColumn::make('requires_ack')->label('ต้องรับทราบ')->boolean(),
                TextColumn::make('reads_count')->label('เปิดอ่าน')->counts('reads'),
                TextColumn::make('acks_count')->label('รับทราบ')
                    ->counts(['reads as acks_count' => fn ($query) => $query->whereNotNull('acknowledged_at')])
                    ->formatStateUsing(fn ($state, Announcement $record) => $record->requires_ack ? "{$state} / {$staff()} คน" : '—'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnnouncements::route('/'),
            'create' => CreateAnnouncement::route('/create'),
            'edit' => EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
