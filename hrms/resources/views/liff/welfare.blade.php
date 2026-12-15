@extends('liff.layout')
@section('title', 'สวัสดิการ')
@section('content')
    @php($person = fn ($e) => $e->full_name.($e->nickname ? " ({$e->nickname})" : ''))
    @foreach ($asked as $ask)
        <section>
            <h2>ขอให้คุณค้ำประกันเงินกู้ <small>ตอบภายใน 2 วันทำงาน</small></h2>
            <div class="row"><span>ผู้กู้</span><b>{{ $ask->loan->employee?->full_name }}</b></div>
            <div class="row"><span>จำนวนเงิน</span><b>{{ number_format($ask->loan->amount) }} บาท</b></div>
            <div class="row"><span>ผ่อน</span><b>{{ $ask->loan->installments }} งวด</b></div>
            <p class="muted" style="margin-top:8px">ผู้ค้ำรับผิดในฐานะผู้ค้ำประกันเมื่อผู้กู้ผิดนัดชำระ (ไม่ใช่ลูกหนี้ร่วม) · ระหว่างค้ำจะกู้หรือค้ำให้คนอื่นไม่ได้</p>
            <form method="post" action="{{ route('liff.loan.respond', $ask) }}">@csrf
                <label class="pick"><input type="checkbox" name="not_spouse" value="1"><span>ข้าพเจ้าไม่ใช่คู่สมรสของผู้กู้</span></label>
                <div class="acts">
                    <button class="danger" name="agree" value="0">ปฏิเสธ</button>
                    <button class="ok" name="agree" value="1">ยินยอมค้ำ</button>
                </div>
            </form>
        </section>
    @endforeach

    @if ($loan)
        <section>
            <h2>คำขอกู้ของฉัน <small>{{ \App\Models\LoanRequest::STATUSES[$loan->status] }}</small></h2>
            <div class="row"><span>ประเภท</span><b>{{ $loan->type }} {{ \App\Models\LoanRequest::TYPES[$loan->type] }}</b></div>
            <div class="row"><span>จำนวนเงิน</span><b>{{ number_format($loan->amount) }} บาท · {{ $loan->installments }} งวด</b></div>
            @foreach ($loan->guarantors as $g)
                <div class="row"><span>ผู้ค้ำ: {{ $g->employee?->full_name }}</span><b class="{{ ['accepted' => 'is-ok', 'declined' => 'is-bad'][$g->status] ?? 'is-warn' }}">{{ \App\Models\LoanGuarantor::STATUSES[$g->status] }}</b></div>
                @if ($g->status === 'declined' && $loan->status === 'guarantors')
                    <form method="post" action="{{ route('liff.loan.replace', $g) }}">@csrf
                        <label for="re{{ $g->id }}">เลือกผู้ค้ำคนใหม่แทน</label>
                        <select id="re{{ $g->id }}" name="employee_id" required><option value="">— เลือก —</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $person($p) }}</option>@endforeach</select>
                        <button>เปลี่ยนผู้ค้ำ</button>
                    </form>
                @endif
            @endforeach
            <p class="muted" style="margin-top:8px">{{ $loan->status === 'pending' ? 'ผู้ค้ำครบแล้ว ฝ่ายบุคคลและผู้อนุมัติกำลังพิจารณา' : 'รอผู้ค้ำประกันยืนยันใน LINE ครบ 2 คน' }}</p>
            <form method="post" action="{{ route('liff.loan.cancel', $loan) }}" onsubmit="return confirm('ยกเลิกคำขอกู้นี้?')">@csrf<button class="danger">ยกเลิกคำขอ</button></form>
        </section>
    @endif

    <section>
        <h2>เงินกู้สวัสดิการ <small>ผลตรวจสิทธิ์เบื้องต้น</small></h2>
        @forelse ($blocks as $block)
            <div class="row"><span>{{ $block['text'] }}</span><b class="is-bad">ยังไม่มีสิทธิ</b></div>
            @if ($block['until'])<p class="muted">มีสิทธิอีกครั้งตั้งแต่ {{ $thai($block['until']) }} {{ $block['until']->year + 543 }}</p>@endif
        @empty
            <p class="is-ok">ผ่านเงื่อนไขที่ระบบตรวจได้</p>
        @endforelse
        <p class="muted" style="margin-top:8px">ฝ่ายบุคคลตรวจเพิ่มตอนพิจารณา: การสอบสวนทางวินัย และการปิดบัญชีเงินกู้ครั้งก่อนครบ 30 วัน</p>
    </section>

    @foreach ($types as $type)
        <section>
            <h2>{{ $type['name'] }} <small>{{ $type['code'] }}</small></h2>
            @if ($type['eligibleFrom'] ?? null)
                <p class="muted">อายุงานยังไม่ถึงเกณฑ์ — มีสิทธิตั้งแต่ {{ $thai($type['eligibleFrom']) }} {{ $type['eligibleFrom']->year + 543 }}</p>
            @elseif (! $hasSalary)
                <div class="row"><span>ผ่อนได้สูงสุด</span><b>{{ $type['installments'] }} งวด</b></div>
                <p class="muted">ยังไม่มีข้อมูลฐานเงินเดือนของคุณในระบบ จึงคำนวณวงเงินไม่ได้ (เพดาน {{ number_format($type['cap']) }} บาท) กรุณาติดต่อฝ่ายบุคคล</p>
            @else
                <div class="row"><span>วงเงินสูงสุด</span><b>{{ number_format($type['max']) }} บาท</b></div>
                <div class="row"><span>ผ่อนได้สูงสุด</span><b>{{ $type['installments'] }} งวด</b></div>
                <div class="scroll" style="margin-top:8px">
                    <table>
                        <thead><tr><th>หักงวดวันที่</th><th>เงินต้น</th><th>ดอกเบี้ย</th><th>รวม</th></tr></thead>
                        <tbody>
                            @foreach ($type['schedule'] as $row)
                                <tr><td>{{ $thai($row['date']) }}</td><td>{{ number_format($row['principal'], 2) }}</td><td>{{ number_format($row['interest'], 2) }}</td><td>{{ number_format($row['principal'] + $row['interest'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted" style="margin-top:8px">ตารางประมาณการเมื่อกู้เต็มวงเงินและรับเงินวันนี้ · ดอกเบี้ยร้อยละ 5 ต่อปี ลดต้นลดดอก</p>
            @endif
        </section>
    @endforeach

    @php($open = collect($types)->filter(fn ($t) => $t['max'] ?? null))
    @if (! $loan && $blocks === [] && $open->isNotEmpty())
        <form method="post" action="{{ route('liff.loan.store') }}">@csrf
            <section>
                <h2>ขอกู้ยืมเงิน</h2>
                <fieldset>
                    <legend>ประเภท</legend>
                    @foreach ($open as $t)
                        <label class="pick"><input type="radio" name="type" value="{{ $t['code'] }}" required @checked(old('type') === $t['code'])>
                            <span>{{ $t['code'] }} {{ $t['name'] }}<small>ไม่เกิน {{ number_format($t['max']) }} บาท · ผ่อนได้ {{ $t['installments'] }} งวด</small></span></label>
                    @endforeach
                </fieldset>
                <label for="purpose">วัตถุประสงค์ / ความจำเป็น</label>
                <textarea id="purpose" name="purpose" maxlength="500" required>{{ old('purpose') }}</textarea>
                <div class="two">
                    <div><label for="amount">จำนวนเงิน (บาท)</label><input id="amount" type="number" name="amount" min="100" step="100" value="{{ old('amount') }}" required></div>
                    <div><label for="installments">จำนวนงวด</label><input id="installments" type="number" name="installments" min="1" max="5" value="{{ old('installments', 1) }}" required></div>
                </div>
                @foreach ([0, 1] as $i)
                    <label for="g{{ $i }}">ผู้ค้ำประกันคนที่ {{ $i + 1 }}</label>
                    <select id="g{{ $i }}" name="guarantors[]" required><option value="">— เลือก —</option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected(old("guarantors.$i") == $p->id)>{{ $person($p) }}</option>@endforeach</select>
                @endforeach
                <p class="muted" style="margin-top:8px">ผู้ค้ำต้องผ่านทดลองงาน อายุงาน 6 เดือนขึ้นไป ไม่อยู่ระหว่างกู้หรือค้ำให้คนอื่น และไม่ใช่คู่สมรสของคุณ</p>
                <label class="pick" style="margin-top:12px"><input type="checkbox" name="declare" value="1" required>
                    <span>ข้าพเจ้าอ่านประกาศ HR.08.009-2568 แล้ว ข้อมูลเป็นความจริง ยินยอมให้หักเงินผ่อนชำระจากค่าจ้างทุกงวด และหักยอดคงค้างจากค่าจ้างงวดสุดท้ายและเงินอื่นที่พึงได้รับเมื่อพ้นสภาพ
                        <small>ข้อมูลความเจ็บป่วยในคำขอ (ถ้ามี) เปิดดูได้เฉพาะฝ่ายบุคคลที่ได้รับมอบหมายและผู้อนุมัติ</small></span></label>
                <button>ส่งคำขอกู้</button>
                <p class="muted" style="margin-top:8px">ขั้นถัดไป: ผู้ค้ำยืนยันใน LINE → ฝ่ายบุคคลตรวจเอกสาร → ผู้อนุมัติพิจารณา → ลงนามสัญญา · เอกสารประกอบยื่นที่ฝ่ายบุคคลไปก่อน</p>
            </section>
        </form>
    @endif
@endsection
