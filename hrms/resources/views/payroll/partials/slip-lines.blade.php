{{-- รายรับ | รายหัก ของสลิป 1 ใบ ($slip จาก PayrollService) — ใช้ทั้งหน้าพนักงานและหน้าพิมพ์ --}}
@php
    $income = collect($slip['lines'])->where('side', 'income')->values();
    // รายหักเรียงตามช่องในแผ่นเงินเดือนของบริษัท (ขาด-ลา-มาสาย และ คืนเงินยืม/ประกัน รวมเป็นบรรทัดเดียว)
    $deduction = collect(\App\Support\Deductions::display($slip['lines']));
@endphp
<div class="pb-slip-cols">
    @foreach ([['รายรับ', $income, $slip['income']], ['รายหัก', $deduction, $slip['deduction']]] as [$title, $rows, $total])
        <table class="pb-pay-table">
            <thead><tr><th>{{ $title }}</th><th class="r">บาท</th></tr></thead>
            <tbody>
                @forelse ($rows as $line)
                    <tr><th scope="row">{{ $line['name'] }}@if ($line['note'])<small>{{ $line['note'] }}</small>@endif</th><td class="r">{{ number_format($line['amount'], 2) }}</td></tr>
                @empty
                    <tr><th scope="row" class="is-nil">–</th><td></td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><th scope="row">รวม{{ $title }}</th><td class="r">{{ number_format($total, 2) }}</td></tr></tfoot>
        </table>
    @endforeach
</div>
<p class="pb-slip-net"><span>เงินได้สุทธิ</span><b>{{ number_format($slip['net'], 2) }}</b><span>บาท</span></p>
