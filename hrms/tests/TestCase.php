<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * เทสต์ล้างฐานข้อมูลทุกครั้ง (RefreshDatabase) จึงต้องอยู่ในหน่วยความจำเสมอ
     * ค่า env ใน phpunit.xml แพ้ตัวแปร DB_DATABASE ของเชลล์ — เคยล้าง database/preview.sqlite ทั้งไฟล์ (10 ธ.ค. 2026)
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);

        return $app;
    }
}
