<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IclockTest extends TestCase
{
    use RefreshDatabase;

    private function device(): Device
    {
        return Device::create(['sn' => 'TEST123', 'name' => 'เครื่องทดสอบ']);
    }

    private function push(string $sn, string $table, string $body)
    {
        return $this->call('POST', "/iclock/cdata?SN={$sn}&table={$table}&Stamp=9999", [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body);
    }

    public function test_unknown_device_is_rejected(): void
    {
        $this->get('/iclock/cdata?SN=NOPE&options=all')->assertStatus(403);
        $this->push('NOPE', 'ATTLOG', "1\t2026-09-17 08:00:00\t0\t1\t0\t0")->assertStatus(403);
        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_handshake_returns_options_with_thai_timezone(): void
    {
        $this->device();

        $response = $this->get('/iclock/cdata?SN=TEST123&options=all&pushver=2.4.1');

        $response->assertOk();
        $this->assertStringContainsString('GET OPTION FROM: TEST123', $response->getContent());
        $this->assertStringContainsString('TimeZone=7', $response->getContent());
        $this->assertSame('2.4.1', Device::first()->push_version);
        $this->assertNotNull(Device::first()->last_seen_at);
    }

    public function test_attlog_is_stored_and_retry_does_not_duplicate(): void
    {
        $this->device();
        $body = "101\t2026-09-17 07:55:12\t0\t1\t0\t0\r\n102\t2026-09-17 08:03:40\t0\t15\t0\t0\r\n";

        $this->push('TEST123', 'ATTLOG', $body)->assertOk()->assertSee('OK: 2');
        $this->push('TEST123', 'ATTLOG', $body)->assertOk()->assertSee('OK: 2');

        $this->assertSame(2, AttendancePunch::count());
        $punch = AttendancePunch::where('pin', '102')->first();
        $this->assertSame('finger', $punch->source);
        $this->assertSame(15, $punch->verify_type);
        $this->assertSame('2026-09-17 08:03:40', $punch->punched_at->format('Y-m-d H:i:s'));
    }

    public function test_non_punch_lines_are_acked_but_not_stored(): void
    {
        $this->device();

        $this->push('TEST123', 'OPERLOG', "OPLOG 4\t0\t2026-09-17 08:00:00\t0\t0\t0\t0\nUSER PIN=5\tName=Test")
            ->assertOk()->assertSee('OK: 2');
        $this->push('TEST123', 'ATTPHOTO', 'binary')->assertOk();

        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_raw_log_drops_biometric_templates_and_passwords(): void
    {
        $this->device();
        $log = storage_path('logs/iclock-raw.log');
        $before = is_file($log) ? filesize($log) : 0;

        $this->push('TEST123', 'OPERLOG', "USER PIN=5\tName=Test\tPasswd=1234\tCard=0\nFP PIN=5\tFID=6\tSize=8\tValid=1\tTMP=SECRETFP\nUSERPIC PIN=5\tSize=8\tContent=SECRETPIC")->assertOk();
        $this->push('TEST123', 'BIODATA', "BIODATA Pin=5\tNo=0\tType=9\tTmp=SECRETFACE")->assertOk();

        $written = substr((string) file_get_contents($log), $before);
        $this->assertStringContainsString('FP PIN=5', $written);
        $this->assertStringContainsString('TMP=[ไม่เก็บ 8 ตัวอักษร]', $written);
        foreach (['SECRETFP', 'SECRETPIC', 'SECRETFACE', '1234'] as $secret) {
            $this->assertStringNotContainsString($secret, $written);
        }
    }

    public function test_command_queue_roundtrip(): void
    {
        $this->device();
        $this->get('/iclock/getrequest?SN=TEST123')->assertOk()->assertSee('OK');

        $command = DeviceCommand::create(['sn' => 'TEST123', 'command' => 'RELOAD OPTIONS']);
        $this->get('/iclock/getrequest?SN=TEST123')->assertSee("C:{$command->id}:RELOAD OPTIONS");
        $this->assertSame('sent', $command->fresh()->status);

        $this->call('POST', '/iclock/devicecmd?SN=TEST123', [], [], [], [], "ID={$command->id}&Return=0&CMD=RELOAD OPTIONS")->assertOk();
        $this->assertSame('done', $command->fresh()->status);
        $this->assertSame(0, $command->fresh()->return_code);
    }
}
