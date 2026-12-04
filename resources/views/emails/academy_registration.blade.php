<!doctype html>
<html>
<body style="font-family:Arial,Helvetica,sans-serif;color:#222;line-height:1.5">
    @if ($isTest)
        <p style="background:#fff3cd;padding:8px 12px;border-radius:6px"><b>This is a test e-mail</b> sent from the FPM Academy page. No real registration was received.</p>
    @endif
    @php $r = $registration; @endphp
    <h2 style="margin:0 0 10px">FPM Academy: new registration</h2>
    <table cellpadding="6" style="border-collapse:collapse" border="1" bordercolor="#e3e3e3">
        <tr><td><b>Course</b></td><td dir="auto">{{ $course ? $course->title : $r->course_id }}</td></tr>
        <tr><td><b>Received</b></td><td>{{ $r->created_at }}</td></tr>
        <tr><td><b>Name</b></td><td dir="auto">{{ $r->name }}</td></tr>
        <tr><td><b>Who</b></td><td>{{ $r->is_guest ? 'Guest (phone confirmed with a code)' : 'Member ' . $r->member_id }}</td></tr>
        <tr><td><b>Phone</b></td><td dir="ltr">{{ $r->phone }}</td></tr>
        @if ($r->email)<tr><td><b>E-mail</b></td><td>{{ $r->email }}</td></tr>@endif
        @if ($r->district || $r->town)<tr><td><b>District / town</b></td><td dir="auto">{{ trim($r->district . ' / ' . $r->town, ' /') }}</td></tr>@endif
        @foreach ($r->answers() as $a)
            <tr><td dir="auto"><b>{{ $a['label'] ?? $a['key'] }}</b></td><td dir="auto" style="white-space:pre-line">{{ $a['value'] ?? '' }}</td></tr>
        @endforeach
        @foreach ($r->files() as $f)
            <tr><td dir="auto"><b>{{ $f['label'] ?? $f['key'] }}</b></td><td dir="auto">{{ $f['name'] ?? 'file' }} (open it in the CMS)</td></tr>
        @endforeach
    </table>
    <p><a href="{{ $link }}" style="background:#f78e1e;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">Open the registrations in the CMS</a></p>
</body>
</html>
