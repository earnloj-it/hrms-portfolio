<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\DeviceLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * ZKTeco ADMS push (iclock protocol) — เครื่องสแกนยิงเข้ามาเอง ไม่มี auth/CSRF
 * port จาก adms public/hook.php (ผ่านสนามจริงแล้ว) + เพิ่ม whitelist SN และกัน punch ซ้ำ
 *
 * บทเรียนจาก adms ที่ต้องคงไว้:
 *  - handshake ต้องตอบ "GET OPTION FROM" พร้อม TimeZone=7 ไม่งั้นเครื่องที่ sync เวลาจาก server จะเพี้ยน (+8)
 *  - ไม่ส่ง Stamp/TransFlag ให้เครื่องใช้ค่าเดิม (กันส่ง log ซ้ำ/หยุดส่ง)
 *  - ack "OK: n" ต้องนับทุกบรรทัดที่ประมวลผล (รวมที่ข้าม) ไม่งั้นเครื่อง retry ก้อนเดิมไม่จบ
 *  - ATTPHOTO/body ใหญ่ = binary ไม่เก็บ
 */
class IclockController
{
    private const TIMEZONE_HOURS = 7; // Asia/Bangkok — ทุกเครื่องอยู่ไทย

    private const CLOCK_AHEAD_WARN_SECONDS = 600;

    // GET /iclock/cdata?SN=..&options=all = handshake | POST /iclock/cdata?SN=..&table=ATTLOG = ส่ง punch
    public function cdata(Request $request): Response
    {
        $device = $this->resolveDevice($request);
        if (! $device) {
            return $this->unknownDevice($request);
        }

        if ($request->isMethod('GET')) {
            $device->update(['push_version' => $request->query('pushver')]);
            $this->deviceLog($request, 'GET /iclock/cdata options='.$request->query('options', '-').' pushver='.$request->query('pushver', '-'));

            return $this->plain(
                "GET OPTION FROM: {$device->sn}\r\n"
                ."ErrorDelay=60\r\n"
                ."Delay=30\r\n"
                ."TransInterval=1\r\n"
                .'TimeZone='.self::TIMEZONE_HOURS."\r\n"
                ."Realtime=1\r\n"
                .'Encrypt=0'
            );
        }

        return $this->ingest($request, $device);
    }

    // GET /iclock/getrequest?SN=.. = heartbeat + รับคำสั่งจากคิวทีละคำสั่ง
    public function getrequest(Request $request): Response
    {
        $device = $this->resolveDevice($request);
        if (! $device) {
            return $this->unknownDevice($request);
        }

        $command = DeviceCommand::where('sn', $device->sn)->where('status', 'pending')->orderBy('id')->first();
        if ($command) {
            $command->update(['status' => 'sent', 'sent_at' => now()]);
            $this->deviceLog($request, "SEND CMD #{$command->id}: {$command->command}");

            return $this->plain("C:{$command->id}:{$command->command}\r\n");
        }

        return $this->plain('OK');
    }

    // POST /iclock/devicecmd?SN=.. body "ID=1&Return=0&CMD=..." (Return >= 0 สำเร็จ)
    public function devicecmd(Request $request): Response
    {
        $device = $this->resolveDevice($request);
        if (! $device) {
            return $this->unknownDevice($request);
        }

        $raw = trim($request->getContent());
        $this->deviceLog($request, 'POST /iclock/devicecmd '.mb_substr($raw, 0, 400));

        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            if (trim($line) === '') {
                continue;
            }
            parse_str(str_replace(' ', '%20', trim($line)), $kv);
            $id = (int) ($kv['ID'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            DeviceCommand::where('id', $id)->where('sn', $device->sn)->update([
                'status' => 'done',
                'done_at' => now(),
                'return_code' => isset($kv['Return']) ? (int) $kv['Return'] : null,
                'raw_result' => mb_substr(trim($line), 0, 500),
            ]);
        }

        return $this->plain('OK');
    }

    private function ingest(Request $request, Device $device): Response
    {
        $table = (string) $request->query('table', '');
        $raw = $request->getContent();

        if (strcasecmp($table, 'ATTPHOTO') === 0 || strlen($raw) > 65536) {
            $this->rawLog($device->sn, $table, 'BINARY '.strlen($raw).' bytes — not stored');

            return $this->plain('OK: 1');
        }
        $this->rawLog($device->sn, $table, $raw);

        $processed = 0;
        $inserted = 0;
        $clockAhead = 0;

        foreach (preg_split('/\r\n|\r|\n|,/', $raw) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $processed++;

            // punch จริง = PIN ตัวเลข + datetime — OPERLOG/USERINFO/ขยะ ข้าม (แต่ยังนับใน ack)
            $data = explode("\t", $line);
            $pin = trim($data[0] ?? '');
            $ts = trim($data[1] ?? '');
            if (strcasecmp($table, 'ATTLOG') !== 0
                || ! preg_match('/^\d+$/', $pin)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $ts)) {
                continue;
            }

            $punch = AttendancePunch::firstOrCreate(
                ['device_sn' => $device->sn, 'pin' => $pin, 'punched_at' => $ts],
                [
                    'source' => 'finger',
                    'status' => $this->intOrNull($data[2] ?? null),
                    'verify_type' => $this->intOrNull($data[3] ?? null),
                    'work_code' => ($data[4] ?? '') !== '' ? trim($data[4]) : null,
                ]
            );
            if ($punch->wasRecentlyCreated) {
                $inserted++;
            }

            $clockAhead = max($clockAhead, strtotime($ts) - time());
        }

        $this->deviceLog($request, "POST /iclock/cdata table={$table} lines={$processed} new={$inserted}");

        // นาฬิกาเครื่องเร็วกว่า server → เวลาออก/OT เพี้ยนทั้งไซต์ (ช้ากว่าแยกไม่ออกจาก push ย้อนหลังตอนออฟไลน์)
        if ($clockAhead >= self::CLOCK_AHEAD_WARN_SECONDS) {
            $minutes = (int) round($clockAhead / 60);
            $this->deviceLog($request, "CLOCK AHEAD +{$minutes} min");
            Log::warning("iclock: device {$device->sn} clock ahead +{$minutes} min");
        }

        return $this->plain('OK: '.$processed);
    }

    private function resolveDevice(Request $request): ?Device
    {
        $sn = (string) $request->query('SN', '');
        $device = $sn !== '' ? Device::where('sn', $sn)->where('is_active', true)->first() : null;

        $device?->update(['last_seen_at' => now(), 'last_ip' => $request->ip()]);

        return $device;
    }

    // เครื่องที่ไม่ได้ลงทะเบียน: ตอบ error ให้เครื่องเก็บ buffer ไว้ (ลงทะเบียนทีหลังข้อมูลไม่หาย)
    private function unknownDevice(Request $request): Response
    {
        Log::notice('iclock: unknown device', ['sn' => $request->query('SN'), 'ip' => $request->ip()]);

        return $this->plain('UNKNOWN DEVICE', 403);
    }

    private function deviceLog(Request $request, string $raw): void
    {
        DeviceLog::create(['sn' => $request->query('SN'), 'ip' => $request->ip(), 'raw_log' => $raw]);
    }

    // เก็บ body ดิบทุกก้อนไว้ไล่ปัญหา (แบบ hook-raw.log ของ adms) — หมุนไฟล์เมื่อเกิน 20MB เก็บรอบก่อนไฟล์เดียว
    private function rawLog(string $sn, string $table, string $body): void
    {
        $file = storage_path('logs/iclock-raw.log');
        if (is_file($file) && filesize($file) > 20 * 1024 * 1024) {
            @rename($file, $file.'.1');
        }
        // PDPA: ไม่เก็บแม่แบบลายนิ้วมือ/ใบหน้า (FP/FACE/BIODATA TMP=) รูป (Content=) และรหัสผ่านบนเครื่อง (Passwd=) — เก็บแค่ความยาว
        $body = preg_replace_callback('/\b(TMP|Content|Passwd)=([^\t\r\n]*)/i', fn (array $m) => "{$m[1]}=[ไม่เก็บ ".strlen($m[2]).' ตัวอักษร]', $body);
        @file_put_contents($file, '['.now()->format('Y-m-d H:i:s')." SN={$sn} table={$table}]\n{$body}\n\n", FILE_APPEND);
    }

    private function intOrNull(?string $value): ?int
    {
        return $value !== null && trim($value) !== '' ? (int) $value : null;
    }

    private function plain(string $body, int $status = 200): Response
    {
        return response($body, $status)->header('Content-Type', 'text/plain');
    }
}
