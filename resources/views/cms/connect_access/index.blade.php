@extends($layout)

@section('content')
<section class="content-header">
    <h1>FPM Connect Access <small>who sees which Workspace screens in the app</small></h1>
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
            <p>
                FPM Workspace is switched <strong>OFF</strong> for <strong>{{ $blockedCount }}</strong> of {{ $members }} members.
            </p>
            <form method="post" action="{{ route('admin.connect-access.workspace-all') }}" style="display:inline" onsubmit="return confirm('Switch the Workspace OFF for ALL {{ $members }} members in the list?');">
                @csrf <input type="hidden" name="enabled" value="0">
                <button type="submit" class="btn btn-danger"><i class="fa fa-power-off"></i> Turn all OFF</button>
            </form>
            <form method="post" action="{{ route('admin.connect-access.workspace-all') }}" style="display:inline" onsubmit="return confirm('Switch the Workspace ON again for everyone (removes every switch)?');">
                @csrf <input type="hidden" name="enabled" value="1">
                <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> Turn all ON</button>
            </form>
            <hr>
            <p class="text-muted">Their roles come from FPM Connect. The Yes / No columns (Minutes, Referrals, Committees, Offices, Local bodies, Tawasoul, Town followers, Personal-info forms) show which Workspace screens the app lets them open. The <strong>Workspace</strong> switch hides the whole FPM Workspace in the app for that member, even if FPM Connect allows them.</p>
            <table id="connect-access-table" class="table table-bordered table-striped">
                <thead><tr><th>Member ID</th><th>Name</th><th>Roles</th><th>Minutes</th><th>Referrals</th>@foreach ($areaColumns as $heading)<th>{{ $heading }}</th>@endforeach<th>Workspace in the app</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['member_id'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['roles'] }}</td>
                        <td>@if ($row['minutes'])<span class="label label-success">Yes</span>@else<span class="label label-default">No</span>@endif</td>
                        <td>@if ($row['referrals'])<span class="label label-success">Yes</span>@else<span class="label label-default">No</span>@endif</td>
                        @foreach ($areaColumns as $key => $heading)
                            <td>@if ($row[$key])<span class="label label-success">Yes</span>@else<span class="label label-default">No</span>@endif</td>
                        @endforeach
                        <td>
                            <form method="post" action="{{ route('admin.connect-access.workspace') }}" class="form-inline" onsubmit="return confirm('{{ $row['blocked'] ? 'Switch the Workspace ON again for this member?' : 'Switch the Workspace OFF for this member?' }}');">
                                @csrf
                                <input type="hidden" name="member_id" value="{{ $row['member_id'] }}">
                                <input type="hidden" name="enabled" value="{{ $row['blocked'] ? 1 : 0 }}">
                                @if ($row['blocked'])
                                    <span class="label label-danger">OFF</span>
                                    <button type="submit" class="btn btn-xs btn-success">Turn on</button>
                                @else
                                    <span class="label label-success">ON</span>
                                    <button type="submit" class="btn btn-xs btn-danger">Turn off</button>
                                @endif
                            </form>
                        </td>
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
