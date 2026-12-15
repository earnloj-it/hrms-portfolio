@extends('liff.layout')
@section('title', 'งาน HR')
@section('content')
    {{-- หัวหน้าฝ่ายบุคคล: ลำดับ 2 ของใบบันทึกเวลา ลาป่วย ลาตามกฎหมาย — เปิดหน้านี้ได้เองโดยไม่ต้องรอข้อความ LINE --}}
    @include('liff.partials.approval-cards', ['empty' => 'ไม่มีรายการรอฝ่ายบุคคลอนุมัติ'])
@endsection
