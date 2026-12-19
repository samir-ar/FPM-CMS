<!doctype html>
<html>
<body style="font-family:Arial,Helvetica,sans-serif;color:#222;line-height:1.5">
    @if ($isTest)
        <p style="background:#fff3cd;padding:8px 12px;border-radius:6px"><b>This is a test e-mail</b> sent from the Membership Applications page. No real application was received.</p>
    @endif
    <h2 style="margin:0 0 10px">New membership application (from the app)</h2>
    @php $a = $application; @endphp
    <table cellpadding="6" style="border-collapse:collapse">
        <tr><td><b>Received</b></td><td>{{ $a->created_at }}</td></tr>
        <tr><td><b>Name</b></td><td dir="auto">{{ $a->fullName() }}</td></tr>
        <tr><td><b>Mother</b></td><td dir="auto">{{ $a->mother_name }}</td></tr>
        <tr><td><b>Date of birth</b></td><td>{{ $a->birth_date instanceof \Carbon\Carbon ? $a->birth_date->format('Y-m-d') : $a->birth_date }}</td></tr>
        <tr><td><b>Gender</b></td><td>{{ \App\V2\MembershipApplication::GENDERS[$a->gender] ?? $a->gender }}</td></tr>
        <tr><td><b>Mobile</b></td><td dir="ltr">{{ $a->phone }}</td></tr>
        <tr><td><b>E-mail</b></td><td dir="ltr">{{ $a->email }}</td></tr>
        <tr><td><b>Membership type</b></td><td dir="auto">{{ \App\V2\MembershipApplication::TYPES[$a->member_type] ?? $a->member_type }}</td></tr>
        <tr><td><b>Place of registration</b></td><td dir="auto">{{ trim(($a->reg_district ?? '') . ' - ' . ($a->reg_town ?? ''), ' -') }}</td></tr>
        <tr><td><b>Place of residence</b></td><td dir="auto">{{ trim($a->res_country . ' - ' . ($a->res_district ?? '') . ' - ' . ($a->res_town ?? ''), ' -') }}</td></tr>
        @if ($a->referrer_name || $a->referrer_phone)
            <tr><td><b>Referrer</b></td><td dir="auto">{{ $a->referrer_name }} {{ $a->referrer_phone }}</td></tr>
        @endif
    </table>
    <p><a href="{{ $link }}" style="background:#f78e1e;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">Open the application in the CMS</a></p>
    <p style="color:#777;font-size:12px">This e-mail contains personal data: do not forward it. The link asks you to log in to the CMS.</p>
</body>
</html>
