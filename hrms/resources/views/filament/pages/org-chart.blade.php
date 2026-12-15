<x-filament-panels::page>
    @php
        $tree = static::tree();
        $reports = $tree['reports'];
        $max = max(1, $tree['tops']->flatMap(fn ($t) => $t['departments']->map->count())->max() ?? 1);
        $canOpen = auth()->user()->can('employee.view');
        $name = fn ($e) => e(trim("{$e->first_name} {$e->last_name}"));
    @endphp
    <div class="pb-org">
        <p class="pb-org-sum">พนักงาน <b>{{ $tree['total'] }}</b> คน · กรรมการกำกับสายงาน <b>{{ $tree['tops']->count() }}</b> ท่าน · วาดจากผู้บังคับบัญชาและกรรมการกำกับสายงานในข้อมูลพนักงาน แก้สายได้ที่หน้าพนักงาน</p>

        @forelse ($tree['tops'] as $top)
            @php $md = $top['employee']; @endphp
            <section class="pb-org-wing">
                <header class="pb-org-top">
                    <div class="pb-org-md">
                        <b>{{ $md->nickname ? 'คุณ'.$md->nickname : $name($md) }}</b>
                        <span>{!! $name($md) !!} · {{ $md->position?->name ?? 'กรรมการ' }}</span>
                    </div>
                    <p><b>{{ $top['count'] }}</b> คน · <b>{{ $top['departments']->count() }}</b> หน่วยงาน</p>
                </header>
                <div class="pb-org-grid">
                    @foreach ($top['departments'] as $dept => $people)
                        <article class="pb-org-dept">
                            <h3><span>{{ $dept }}</span><small>{{ $people->count() }} คน</small></h3>
                            <div class="pb-org-bar" aria-hidden="true"><i style="width: {{ round($people->count() / $max * 100, 1) }}%"></i></div>
                            <ul>
                                @foreach ($people as $e)
                                    @php $lead = $reports->get($e->id, 0); @endphp
                                    <li @class(['is-lead' => $lead])>
                                        <a class="pb-org-person" @if ($canOpen) href="{{ \App\Filament\Resources\Employees\EmployeeResource::getUrl('view', ['record' => $e]) }}" @endif>
                                            <span class="pb-org-name">{!! $name($e) !!}@if ($e->nickname) <small>{{ $e->nickname }}</small>@endif</span>
                                            <span class="pb-org-code">{{ $e->employee_code }}</span>
                                            <span class="pb-org-pos">{{ $e->position?->name ?? '–' }}@if ($e->manager && $e->manager_id !== $md->id) · ล.1 คุณ{{ $e->manager->nickname ?: $e->manager->first_name }}@endif @if ($e->hasOwnLine()) · ข้อยกเว้นรายคน @endif @if ($e->site_id && $e->department?->site_id && $e->site_id != $e->department->site_id) · ประจำ {{ $e->site?->name }} @endif</span>
                                            @if ($lead)<em class="pb-tag">อนุมัติ {{ $lead }}</em>@endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="pb-panel pb-org-empty">ยังไม่มีสายอนุมัติในข้อมูลพนักงาน ตั้ง "ผู้บังคับบัญชา" และ "กรรมการที่กำกับสายงาน" ที่หน้าพนักงาน หรือนำเข้าจากไฟล์สายอนุมัติที่ HR ตรวจแล้ว</div>
        @endforelse

        @if ($tree['unassigned']->isNotEmpty())
            <section class="pb-panel">
                <h3 class="pb-hr-sub">ยังไม่ได้กำหนดสายอนุมัติ <small>{{ $tree['unassigned']->count() }} คน · ไม่อยู่ในผังจนกว่าจะตั้งผู้บังคับบัญชาหรือกรรมการกำกับสายงาน</small></h3>
                <p class="pb-org-todo">
                    @foreach ($tree['unassigned'] as $e)
                        @if ($canOpen)<a href="{{ \App\Filament\Resources\Employees\EmployeeResource::getUrl('edit', ['record' => $e]) }}">{!! $name($e) !!}</a>@else<span>{!! $name($e) !!}</span>@endif
                    @endforeach
                </p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
