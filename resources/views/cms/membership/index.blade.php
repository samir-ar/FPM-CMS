@extends($layout)

@section('content')
<section class="content-header">
    <h1>Membership Applications <small>sent with "Apply For Membership" in the app</small></h1>
</section>

<section class="content">
    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Who gets the e-mail</h3></div>
        <div class="box-body">
            <form method="POST" action="{{ route('admin.membership-applications.emails') }}">
                @csrf
                <div class="form-group">
                    <label>E-mail addresses (one per line, or separated by commas)</label>
                    <textarea class="form-control" rows="3" dir="ltr" name="emails" placeholder="name@fpmlb.org, other@fpmlb.org">{{ old('emails', $emails) }}</textarea>
                    <p class="help-block">Every new application is e-mailed to these addresses with all the answers. Empty = no e-mail (the applications are still kept in the list below). The e-mail contains personal data: choose the addresses carefully.</p>
                </div>
                <button type="submit" class="btn btn-primary">Save addresses</button>
            </form>
            <form method="POST" action="{{ route('admin.membership-applications.test-email') }}" style="display:inline-block;margin-top:10px">
                @csrf
                <button type="submit" class="btn btn-default"><i class="fa fa-envelope-o"></i> Send a test e-mail</button>
                <span class="text-muted">Save first: the test goes to the saved addresses and is marked TEST.</span>
            </form>
        </div>
    </div>

    <div style="margin-bottom:12px">
        @foreach (\App\V2\MembershipApplication::STATUSES as $key => $label)
            <span class="label label-default" style="margin-right:6px;font-size:12px">{{ $label }}: {{ $counts[$key] ?? 0 }}</span>
        @endforeach
    </div>

    <div class="box box-default">
        <div class="box-body">
            <form method="GET" action="{{ route('admin.membership-applications.index') }}" class="form-inline" style="margin-bottom:12px">
                <select name="status" class="form-control">
                    <option value="">Any status</option>
                    @foreach (\App\V2\MembershipApplication::STATUSES as $key => $label)
                        <option value="{{ $key }}" @if (request('status') === $key) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Name, phone or e-mail">
                <button type="submit" class="btn btn-default">Filter</button>
            </form>

            <table class="table table-striped table-hover">
                <thead><tr><th>#</th><th>Received</th><th>Name</th><th>Type</th><th>Mobile</th><th>Registration</th><th>Status</th><th>E-mail sent</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td>{{ $r->id }}</td>
                        <td>{{ $r->created_at }}</td>
                        <td dir="auto">{{ $r->fullName() }}</td>
                        <td dir="auto">{{ \App\V2\MembershipApplication::TYPES[$r->member_type] ?? $r->member_type }}</td>
                        <td dir="ltr">{{ $r->phone }}</td>
                        <td dir="auto">{{ trim(($r->reg_district ?? '') . ' - ' . ($r->reg_town ?? ''), ' -') }}</td>
                        <td>{{ \App\V2\MembershipApplication::STATUSES[$r->status] ?? $r->status }}</td>
                        <td>{{ $r->mail_sent ? 'yes' : 'no' }}</td>
                        <td><a class="btn btn-xs btn-default" href="{{ route('admin.membership-applications.show', $r->id) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted">No applications yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $rows->links() }}
        </div>
    </div>
</section>
@endsection
