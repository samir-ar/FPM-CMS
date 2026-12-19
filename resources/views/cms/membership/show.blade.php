@extends($layout)

@section('content')
<section class="content-header">
    <h1>Membership application #{{ $a->id }} <small><a href="{{ route('admin.membership-applications.index') }}">back to the list</a></small></h1>
</section>

<section class="content">
    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="box box-default">
        <div class="box-body">
            <table class="table">
                <tr><th style="width:220px">Received</th><td>{{ $a->created_at }}</td></tr>
                <tr><th>Name</th><td dir="auto">{{ $a->fullName() }}</td></tr>
                <tr><th>Mother</th><td dir="auto">{{ $a->mother_name }}</td></tr>
                <tr><th>Date of birth</th><td>{{ \Carbon\Carbon::parse($a->birth_date)->format('Y-m-d') }}</td></tr>
                <tr><th>Gender</th><td>{{ \App\V2\MembershipApplication::GENDERS[$a->gender] ?? $a->gender }}</td></tr>
                <tr><th>Mobile</th><td dir="ltr">{{ $a->phone }}</td></tr>
                <tr><th>E-mail</th><td dir="ltr">{{ $a->email }}</td></tr>
                <tr><th>Membership type</th><td dir="auto">{{ \App\V2\MembershipApplication::TYPES[$a->member_type] ?? $a->member_type }}</td></tr>
                <tr><th>Place of registration</th><td dir="auto">{{ trim(($a->reg_district ?? '') . ' - ' . ($a->reg_town ?? ''), ' -') }}</td></tr>
                <tr><th>Place of residence</th><td dir="auto">{{ trim($a->res_country . ' - ' . ($a->res_district ?? '') . ' - ' . ($a->res_town ?? ''), ' -') }}</td></tr>
                <tr><th>Referrer</th><td dir="auto">{{ $a->referrer_name }} {{ $a->referrer_phone }}</td></tr>
                <tr><th>E-mail to the team sent</th><td>{{ $a->mail_sent ? 'yes' : 'no' }}</td></tr>
            </table>

            <form method="POST" action="{{ route('admin.membership-applications.update', $a->id) }}">
                @csrf
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" class="form-control" style="max-width:240px">
                        @foreach (\App\V2\MembershipApplication::STATUSES as $key => $label)
                            <option value="{{ $key }}" @if ($a->status === $key) selected @endif>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Private note</label>
                    <textarea class="form-control" rows="3" name="note">{{ old('note', $a->note) }}</textarea>
                </div>
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
</section>
@endsection
