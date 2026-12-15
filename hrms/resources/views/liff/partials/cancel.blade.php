@if ($r->isPending() && ! $r->isManagedElsewhere())
    <form method="post" action="{{ route('liff.cancel', [$kind, $r->id]) }}" onsubmit="return confirm('ยกเลิกรายการนี้?')">@csrf<button class="small danger">ยกเลิก</button></form>
@endif
