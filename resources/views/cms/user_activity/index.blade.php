@extends('layouts.cms')

@section('content')
<div class="alert alert-info">
    <strong>Note:</strong> Activity tracking started on {{ \Carbon\Carbon::parse($trackingStartedAt)->format('F j, Y') }}.
    Numbers only reflect real usage from that date forward — there is no way to reconstruct activity from before it.
    Accuracy (especially the "dormant" list) improves the longer this runs.
</div>

<div class="row">
    <div class="col-xs-12">
        <div style="display:flex; flex-wrap:nowrap; gap:10px;">
            <div style="flex:1 1 0; min-width:0;">
                <div class="small-box bg-aqua" style="cursor:pointer" onclick="openActivityModal('today', 'Active Today')">
                    <div class="inner">
                        <h3>{{ number_format($dau) }}</h3>
                        <p>Active Today <span style="float:right; font-size:13px; opacity:0.85;">{{ number_format($newToday) }} new</span></p>
                    </div>
                    <div class="icon"><i class="fa fa-bolt"></i></div>
                </div>
            </div>
            <div style="flex:1 1 0; min-width:0;">
                <div class="small-box bg-green" style="cursor:pointer" onclick="openActivityModal('week', 'Active This Week')">
                    <div class="inner">
                        <h3>{{ number_format($wau) }}</h3>
                        <p>Active This Week</p>
                    </div>
                    <div class="icon"><i class="fa fa-calendar-check-o"></i></div>
                </div>
            </div>
            <div style="flex:1 1 0; min-width:0;">
                <div class="small-box bg-yellow" style="cursor:pointer" onclick="openActivityModal('month', 'Active This Month')">
                    <div class="inner">
                        <h3>{{ number_format($mau) }}</h3>
                        <p>Active This Month</p>
                    </div>
                    <div class="icon"><i class="fa fa-calendar"></i></div>
                </div>
            </div>
            <div style="flex:1 1 0; min-width:0;">
                <div class="small-box bg-red" style="cursor:pointer" onclick="openActivityModal('year', 'Active This Year')">
                    <div class="inner">
                        <h3>{{ number_format($yau) }}</h3>
                        <p>Active This Year</p>
                    </div>
                    <div class="icon"><i class="fa fa-calendar-o"></i></div>
                </div>
            </div>
            <div style="flex:1 1 0; min-width:0;">
                <div class="small-box bg-purple" style="cursor:pointer" onclick="openActivityModal('decade', 'Active (Last 10 Years)')">
                    <div class="inner">
                        <h3>{{ number_format($tenYearActive) }}</h3>
                        <p>Active (Last 10 Years)</p>
                    </div>
                    <div class="icon"><i class="fa fa-history"></i></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="activityMembersModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="activityMembersModalTitle">Active Members</h4>
            </div>
            <div class="modal-body">
                <div class="row" style="margin-bottom: 15px;">
                    <div class="col-sm-6">
                        <select id="activityDistrictFilter" class="form-control">
                            <option value="">All districts</option>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <select id="activityTownFilter" class="form-control">
                            <option value="">All towns</option>
                        </select>
                    </div>
                </div>
                <div class="row" style="margin-bottom: 10px;">
                    <div class="col-sm-6">
                        <label style="font-weight:normal; cursor:pointer; margin:6px 0 0 0;">
                            <input type="checkbox" id="activityOnlyNew"> Show only new members <span class="text-muted">(جديد)</span>
                        </label>
                    </div>
                    <div class="col-sm-6 text-right">
                        <button type="button" id="activityExportBtn" class="btn btn-success btn-sm"><i class="fa fa-file-excel-o"></i> Export to Excel</button>
                    </div>
                </div>
                <p id="activityMembersCount" class="text-muted"></p>
                <div style="max-height: 55vh; overflow-y: auto;">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Member ID</th>
                                <th>Name</th>
                                <th>District</th>
                                <th>Town</th>
                                <th>Mobile</th>
                                <th>App version</th>
                                <th>Last Activity</th>
                            </tr>
                        </thead>
                        <tbody id="activityMembersModalBody">
                            <tr><td colspan="7" class="text-center text-muted">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Daily Active Members — Last 30 Days</h3>
    </div>
    <div class="box-body">
        <div id="activity-trend-chart" style="height: 260px;"></div>
    </div>
</div>

<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Daily Active Members, News and Events — Last 30 Days</h3>
    </div>
    <div class="box-body">
        <p class="text-muted">
            Blue line = members active that day (left scale). Orange line = news posts created that day, purple line = events created that day (right scale).
            Hover a day to see the numbers. Shows whether activity rises around publishing; it does not prove that publishing caused it.
        </p>
        <div id="content-vs-activity-chart" style="height: 280px;"></div>
        <div id="content-vs-activity-tip" style="display:none; position:absolute; z-index:1000; background:rgba(255,255,255,.95); border:2px solid #ddd; border-radius:10px; padding:8px 12px; font-size:12px; text-align:center; box-shadow:0 1px 4px rgba(0,0,0,.15); pointer-events:none;"></div>
    </div>
</div>

<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Periodically Active Members — Rolling 30-Day Window</h3>
    </div>
    <div class="box-body">
        <p class="text-muted">
            Counts anyone active at <strong>any point in the trailing 30 days</strong>, not just that exact
            day — so a member who opens the app every couple of weeks shows up as active throughout their
            normal rhythm, instead of looking "gone" on the days in between.
        </p>
        <div id="periodic-trend-chart" style="height: 260px;"></div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">Engagement Frequency — Last 30 Days</h3>
            </div>
            <div class="box-body">
                <table class="table">
                    <tr>
                        <td>Power users (active 20+ of last 30 days)</td>
                        <td class="text-right"><strong>{{ number_format($powerUsers) }}</strong></td>
                    </tr>
                    <tr>
                        <td>Regular users (active 5–19 of last 30 days)</td>
                        <td class="text-right"><strong>{{ number_format($regularUsers) }}</strong></td>
                    </tr>
                    <tr>
                        <td>Casual users (active 1–4 of last 30 days)</td>
                        <td class="text-right"><strong>{{ number_format($casualUsers) }}</strong></td>
                    </tr>
                    <tr>
                        <td>Total registered members</td>
                        <td class="text-right"><strong>{{ number_format($totalMembers) }}</strong></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">Most Engaged Members</h3>
            </div>
            <div class="box-body" style="max-height: 320px; overflow-y: auto;">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Member ID</th>
                            <th>Days Active</th>
                            <th>Last Active</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($mostEngaged as $m)
                        <tr>
                            <td>{{ $m->name }}</td>
                            <td>{{ $m->member_id }}</td>
                            <td>{{ $m->days_active }}</td>
                            <td>{{ $m->last_active }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center text-muted">No activity recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Dormant Members (no activity in 30+ days, or never)</h3>
    </div>
    <div class="box-body" style="max-height: 400px; overflow-y: auto;">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Member ID</th>
                    <th>Last Active</th>
                </tr>
            </thead>
            <tbody>
                @forelse($dormant as $d)
                <tr>
                    <td>{{ $d->name }}</td>
                    <td>{{ $d->member_id }}</td>
                    <td>{{ $d->last_active ?? 'Never (since tracking began)' }}</td>
                </tr>
                @empty
                <tr><td colspan="3" class="text-center text-muted">No dormant members found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('footer_resources')
<script src="{{ url('bower_components/Flot/jquery.flot.js') }}"></script>
<script>
    var activityModalMembers = [];
    var activityModalUrl = '';   // the list the popup is showing; its Excel file is this + '/export'

    function escapeHtml(s) {
        return $('<div>').text(s == null ? '' : s).html();
    }

    function renderActivityRows(members) {
        $('#activityMembersCount').text(
            members.length === 1 ? '1 member' : members.length + ' members'
        );
        if (!members.length) {
            $('#activityMembersModalBody').html('<tr><td colspan="7" class="text-center text-muted">No members found.</td></tr>');
            return;
        }
        var rows = members.map(function (m) {
            var rowAttrs = m.is_new ? ' style="background-color:#dff5e1;"' : '';
            var nameCell = escapeHtml(m.name || '—') + (m.is_new ? ' <span style="color:#1e8a43; font-size:11px; font-weight:bold;">(جديد)</span>' : '');
            return '<tr' + rowAttrs + '>' +
                '<td>' + escapeHtml(m.member_id || '—') + '</td>' +
                '<td>' + nameCell + '</td>' +
                '<td>' + escapeHtml(m.district || '—') + '</td>' +
                '<td>' + escapeHtml(m.town || '—') + '</td>' +
                '<td>' + escapeHtml(m.mobile || '—') + '</td>' +
                '<td>' + escapeHtml(m.app_version || '—') + '</td>' +
                '<td>' + escapeHtml(m.last_active || '—') + '</td>' +
                '</tr>';
        }).join('');
        $('#activityMembersModalBody').html(rows);
    }

    function applyActivityFilters() {
        var district = $('#activityDistrictFilter').val();
        var town = $('#activityTownFilter').val();
        var onlyNew = $('#activityOnlyNew').is(':checked');
        var filtered = activityModalMembers.filter(function (m) {
            return (!district || m.district === district) && (!town || m.town === town) && (!onlyNew || m.is_new);
        });
        renderActivityRows(filtered);
    }

    function populateActivityDistrictOptions() {
        var districts = activityModalMembers
            .map(function (m) { return m.district; })
            .filter(function (d, i, arr) { return d && arr.indexOf(d) === i; })
            .sort();
        var options = '<option value="">All districts</option>';
        districts.forEach(function (d) { options += '<option value="' + escapeHtml(d) + '">' + escapeHtml(d) + '</option>'; });
        $('#activityDistrictFilter').html(options);
    }

    function populateActivityTownOptions(district) {
        var towns = activityModalMembers
            .filter(function (m) { return !district || m.district === district; })
            .map(function (m) { return m.town; })
            .filter(function (t, i, arr) { return t && arr.indexOf(t) === i; })
            .sort();
        var options = '<option value="">All towns</option>';
        towns.forEach(function (t) { options += '<option value="' + escapeHtml(t) + '">' + escapeHtml(t) + '</option>'; });
        $('#activityTownFilter').html(options);
    }

    $('#activityDistrictFilter').on('change', function () {
        populateActivityTownOptions($(this).val());
        applyActivityFilters();
    });
    $('#activityTownFilter').on('change', applyActivityFilters);
    $('#activityOnlyNew').on('change', applyActivityFilters);

    // Excel file with exactly what the popup shows now (same tile, same filters)
    $('#activityExportBtn').on('click', function () {
        if (!activityModalUrl) { return; }
        var params = $.param({
            'new': $('#activityOnlyNew').is(':checked') ? 1 : 0,
            'district': $('#activityDistrictFilter').val() || '',
            'town': $('#activityTownFilter').val() || ''
        });
        window.location = activityModalUrl + '/export?' + params;
    });

    function openActivityModalFromUrl(url, title) {
        activityModalUrl = url;
        $('#activityOnlyNew').prop('checked', false);
        $('#activityMembersModalTitle').text(title);
        $('#activityMembersModalBody').html('<tr><td colspan="5" class="text-center text-muted">Loading...</td></tr>');
        $('#activityMembersCount').text('');
        $('#activityDistrictFilter').html('<option value="">All districts</option>');
        $('#activityTownFilter').html('<option value="">All towns</option>');
        $('#activityMembersModal').modal('show');

        $.getJSON(url, function (members) {
            activityModalMembers = members;
            populateActivityDistrictOptions();
            populateActivityTownOptions('');
            renderActivityRows(members);
        }).fail(function () {
            $('#activityMembersModalBody').html('<tr><td colspan="5" class="text-center text-muted">Failed to load.</td></tr>');
        });
    }

    function openActivityModal(period, title) {
        openActivityModalFromUrl('{{ url('admin/user-activity/members') }}/' + period, title);
    }

    function openActivityModalByDate(date, title) {
        openActivityModalFromUrl('{{ url('admin/user-activity/members-by-date') }}/' + date, title);
    }

    $(function () {
        var rows = @json($contentChartData);
        var activeSeries = [], newsSeries = [], eventsSeries = [], ticks = [];
        rows.forEach(function (r, i) {
            activeSeries.push([i, r.active]);
            newsSeries.push([i, r.news]);
            eventsSeries.push([i, r.events]);
            if (i % 2 === 0) { ticks.push([i, r.label]); }
        });
        var maxContent = Math.max.apply(null, rows.map(function (r) { return Math.max(r.news, r.events); }).concat([1]));
        var plot = $.plot('#content-vs-activity-chart', [
            { label: 'Active members', data: activeSeries, color: '#00c0ef', yaxis: 1, lines: { show: true }, points: { show: true } },
            { label: 'News', data: newsSeries, color: '#f39c12', yaxis: 2, lines: { show: true }, points: { show: true } },
            { label: 'Events', data: eventsSeries, color: '#605ca8', yaxis: 2, lines: { show: true }, points: { show: true } }
        ], {
            grid: { hoverable: true, borderWidth: 1, borderColor: '#f3f3f3', tickColor: '#f3f3f3' },
            xaxis: { ticks: ticks, tickLength: 0 },
            yaxes: [
                { min: 0 },
                { min: 0, max: Math.ceil(maxContent * 1.2), position: 'right', tickDecimals: 0 }
            ],
            legend: { position: 'nw' }
        });
        // Popup like the other charts: appears for the nearest day while the mouse is over the chart.
        // Moved to <body> so its position is measured from the page, not from the chart box (the box is positioned, which pushed the popup away from the mouse).
        var tip = $('#content-vs-activity-tip').appendTo('body');
        $('#content-vs-activity-chart').on('plothover', function (event, pos) {
            var i = Math.round(pos.x);
            if (isNaN(i) || i < 0 || i >= rows.length) { tip.hide(); return; }
            var r = rows[i];
            tip.html('<div style="font-weight:bold;margin-bottom:2px">' + r.label + '</div>' +
                '<div style="color:#00c0ef">Active members: ' + r.active + '</div>' +
                '<div style="color:#f39c12">News: ' + r.news + '</div>' +
                '<div style="color:#605ca8">Events: ' + r.events + '</div>')
               .css({ top: pos.pageY + 12, left: pos.pageX + 12 }).show();
        }).on('mouseleave', function () { tip.hide(); });
    });

    $(function () {
        var dailyChart = Morris.Line({
            element: 'activity-trend-chart',
            data: @json($trendChartData),
            xkey: 'day',
            ykeys: ['active'],
            labels: ['Active Members'],
            lineColors: ['#00c0ef'],
            resize: true,
            smooth: false,
            parseTime: false,
        });

        // Click a point to see who was active that exact day - same popup
        // as the tiles above, just scoped to one day instead of a period.
        dailyChart.on('click', function (i, row) {
            openActivityModalByDate(row.date, 'Active on ' + row.day);
        });
        $('#activity-trend-chart').css('cursor', 'pointer');

        Morris.Line({
            element: 'periodic-trend-chart',
            data: @json(collect($periodicLabels)->map(fn($label, $i) => ['day' => $label, 'active' => $periodicValues[$i]])),
            xkey: 'day',
            ykeys: ['active'],
            labels: ['Periodically Active Members'],
            lineColors: ['#00a65a'],
            resize: true,
            smooth: false,
            parseTime: false,
        });
    });
</script>
@endsection
