<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportApproversTest extends TestCase
{
    use RefreshDatabase;

    public function test_fills_approvers_from_rows_hr_checked(): void
    {
        $md = Employee::create(['employee_code' => '51001', 'first_name' => 'กรรมการ']);
        $pm = Employee::create(['employee_code' => '67004', 'first_name' => 'พีเอ็ม']);
        $a = Employee::create(['employee_code' => '64002', 'first_name' => 'โฟร์แมน']);
        $b = Employee::create(['employee_code' => '65005', 'first_name' => 'ไอที']);

        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('สายอนุมัติ')->fromArray([
            ['รหัส', 'ชื่อ', 'หน่วยงาน', 'ตำแหน่ง', 'ผู้อนุมัติลำดับ 1', 'ลำดับ 2', 'OT', 'HR ตรวจแล้ว'],
            ['64002', 'โฟร์แมน', '', '', '67004 ธีรวัฒน์ (โอ)', '51001 ชยพล', '67004 ธีรวัฒน์ (โอ)', 'ถูกต้อง'],
            ['65005', 'ไอที', '', '', '51001 ชยพล', '51001 ชยพล', '51001 ชยพล', null],
            ['51001', 'กรรมการ', '', '', '51001 ชยพล', null, null, 'ถูกต้อง'],
        ]);
        $file = tempnam(sys_get_temp_dir(), 'approvers').'.xlsx';
        (new Xlsx($book))->save($file);

        $this->artisan('hr:import-approvers', ['file' => $file])
            ->expectsOutputToContain('อนุมัติเอกสารของตัวเองไม่ได้')
            ->expectsOutputToContain('HR ยังไม่ติ๊กตรวจ (ข้าม) 1 คน: 65005')
            ->assertSuccessful();

        $this->assertSame([$pm->id, $md->id], [$a->fresh()->manager_id, $a->fresh()->director_id]);
        $this->assertNull($b->fresh()->manager_id);
        $this->assertNull($md->fresh()->manager_id);

        $this->artisan('hr:import-approvers', ['file' => $file, '--all' => true])->assertSuccessful();
        @unlink($file);
        $this->assertSame($md->id, $b->fresh()->manager_id);
    }
}
