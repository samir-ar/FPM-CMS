@extends($layout)

@section('content')
<section class="content-header">
    <h1>FPM Connect Access <small>who sees Minutes and Referrals in the app</small></h1>
</section>

<section class="content">
    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Refresh now</h3></div>
        <div class="box-body">
            <p>
                The app shows Minutes and Referrals only to members who have an active FPM Connect account with the right role.
                This list is copied from FPM Connect by itself at <strong>07:00, 13:00 and 19:00</strong>.
                After you change someone's role in FPM Connect, press the button to copy it now.
            </p>
            <p><strong>{{ $members }}</strong> members currently have access.</p>
            <form method="post" action="{{ route('admin.connect-access.refresh') }}" onsubmit="var b=this.querySelector('button');b.disabled=true;b.innerHTML='<i class=&quot;fa fa-spinner fa-spin&quot;></i> Refreshing...';">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="fa fa-refresh"></i> Refresh now</button>
            </form>
        </div>
    </div>

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Last refreshes</h3></div>
        <div class="box-body">
            <table class="table table-bordered table-striped">
                <thead><tr><th>When (server time)</th><th>Started by</th><th>Result</th><th>Members</th><th>Ambiguous</th><th>Note</th></tr></thead>
                <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td>{{ $run->ran_at }}</td>
                        <td>{{ $run->trigger === 'admin' ? 'Button' : ($run->trigger === 'schedule' ? 'Automatic' : 'Command') }}</td>
                        <td>@if ($run->ok)<span class="label label-success">ok</span>@else<span class="label label-danger">refused</span>@endif</td>
                        <td>{{ $run->rows }}</td>
                        <td>{{ $run->ambiguous }}</td>
                        <td>{{ $run->message }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">No refresh has run yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Members who have access ({{ $members }})</h3></div>
        <div class="box-body">
            <p class="text-muted">Their roles come from FPM Connect. "Minutes" and "Referrals" show what the app lets them open.</p>
            <table id="connect-access-table" class="table table-bordered table-striped">
                <thead><tr><th>Member ID</th><th>Name</th><th>Roles</th><th>Minutes</th><th>Referrals</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['member_id'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['roles'] }}</td>
                        <td>@if ($row['minutes'])<span class="label label-success">Yes</span>@else<span class="label label-default">No</span>@endif</td>
                        <td>@if ($row['referrals'])<span class="label label-success">Yes</span>@else<span class="label label-default">No</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection

@section('footer_resources')
<script>
    $(function () {
        $('#connect-access-table').DataTable({ pageLength: 25, order: [[1, 'asc']], lengthChange: false });
    });
</script>
@endsection
