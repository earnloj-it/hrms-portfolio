<?php

namespace App\Support;

/** ขอบเขตข้อมูลของ role — เรียงจากแคบไปกว้าง (department กับ site กว้างเท่ากันคนละแกน) */
final class DataScope
{
    public const SELF = 'self';

    public const TEAM = 'team';

    public const DEPARTMENT = 'department';

    public const SITE = 'site';

    public const ALL = 'all';

    public const LABELS = [
        self::SELF => 'เฉพาะตัวเอง',
        self::TEAM => 'ตัวเอง + ลูกทีมตามสายบังคับบัญชา',
        self::DEPARTMENT => 'ทั้งหน่วยงานของตัวเอง',
        self::SITE => 'ทั้งไซต์งานของตัวเอง',
        self::ALL => 'ทั้งบริษัท',
    ];

    private const RANK = [self::SELF => 0, self::TEAM => 1, self::DEPARTMENT => 2, self::SITE => 2, self::ALL => 3];

    /** เลือก scope ที่กว้างที่สุดจากหลาย role */
    public static function widest(iterable $scopes): string
    {
        $best = self::SELF;
        foreach ($scopes as $scope) {
            if ((self::RANK[$scope] ?? -1) > self::RANK[$best]) {
                $best = $scope;
            }
        }

        return $best;
    }
}
