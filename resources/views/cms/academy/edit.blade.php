@extends('layouts.cms')

@section('header_resources')
<style>
    .ac-rows td { vertical-align: top !important; }
    .ac-help { color: #778; font-size: 12px; margin-top: 4px; }
</style>
@endsection

@section('content')
@php
    $old = fn ($k, $v) => old($k, $v);
    $dt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('Y-m-d\TH:i') : '';
    $info = old('info', $course->exists ? $course->infoLines() : []);
    $rows = old('items', $items->map(fn ($i) => ['id' => $i->id, 'label' => $i->label, 'hint' => $i->hint, 'input' => $i->input, 'options' => $i->options, 'required' => $i->required, 'active' => $i->is_active])->all());
@endphp
<form method="post" enctype="multipart/form-data" id="courseForm"
      action="{{ $course->exists ? route('admin.academy-courses.update', $course->id) : route('admin.academy-courses.store') }}">
@csrf
<div class="row">
    <div class="col-md-12" style="margin-bottom:10px">
        <a href="{{ route('admin.academy-courses.index') }}" class="btn btn-default"><i class="fa fa-arrow-left"></i> Courses</a>
        @if ($course->exists)
            <a href="{{ route('admin.academy-registrations.index', $course->id) }}" class="btn btn-default">Registrations</a>
        @endif
    </div>

    {{-- 1. the course --}}
    <div class="col-md-7">
        <div class="box box-primary">
            <div class="box-header with-border"><h3 class="box-title">The course (what the app shows)</h3></div>
            <div class="box-body">
                <div class="form-group"><label>Title *</label>
                    <input type="text" name="title" class="form-control" dir="auto" maxlength="255" required value="{{ $old('title', $course->title) }}"></div>
                <div class="form-group"><label>Short line under the title</label>
                    <input type="text" name="summary" class="form-control" dir="auto" maxlength="255" value="{{ $old('summary', $course->summary) }}" placeholder="e.g. 5 sessions, from 10 January">
                    <div class="ac-help">Shown in the list of courses, under the title.</div></div>
                <div class="form-group"><label>Description</label>
                    <textarea name="description" class="form-control" dir="auto" rows="7">{{ $old('description', $course->description) }}</textarea></div>
                <div class="form-group"><label>Place</label>
                    <input type="text" name="place" class="form-control" dir="auto" maxlength="255" value="{{ $old('place', $course->place) }}"></div>

                <div class="row">
                    <div class="col-sm-6 form-group"><label>Brochure picture</label>
                        @if ($course->image_path)
                            <div style="margin-bottom:6px"><a href="{{ route('admin.academy-courses.file', [$course->id, 'image']) }}" target="_blank"><img src="{{ route('admin.academy-courses.file', [$course->id, 'image']) }}" style="max-width:100%;max-height:160px;border-radius:6px"></a></div>
                            <label style="font-weight:normal"><input type="checkbox" name="remove_image" value="1"> Remove the picture</label>
                        @endif
                        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" class="form-control">
                        <div class="ac-help">JPG / PNG, 8 MB at most. The post picture in the list and on the course screen.</div></div>
                    <div class="col-sm-6 form-group"><label>Brochure PDF (optional)</label>
                        @if ($course->pdf_path)
                            <div style="margin-bottom:6px"><a href="{{ route('admin.academy-courses.file', [$course->id, 'pdf']) }}" target="_blank"><i class="fa fa-file-pdf-o"></i> {{ $course->pdf_name ?: 'brochure.pdf' }}</a></div>
                            <label style="font-weight:normal"><input type="checkbox" name="remove_pdf" value="1"> Remove the PDF</label>
                        @endif
                        <input type="file" name="pdf" accept=".pdf" class="form-control">
                        <div class="ac-help">20 MB at most. The app shows an "Open the brochure" button.</div></div>
                </div>
            </div>
        </div>

        {{-- 2. information lines --}}
        <div class="box box-default">
            <div class="box-header with-border"><h3 class="box-title">Extra information (shown on the course screen)</h3>
                <div class="ac-help">Any lines you want, e.g. Trainer / Price / Language / Certificate. Empty lines are ignored.</div></div>
            <div class="box-body no-padding">
                <table class="table table-bordered ac-rows" style="margin:0"><thead><tr><th style="width:35%">Title</th><th>Value</th><th style="width:110px"></th></tr></thead>
                    <tbody id="infoBody">
                    @foreach ($info as $line)
                        <tr><td><input type="text" class="form-control" dir="auto" name="info[0][label]" value="{{ $line['label'] ?? '' }}" maxlength="191"></td>
                            <td><input type="text" class="form-control" dir="auto" name="info[0][value]" value="{{ $line['value'] ?? '' }}"></td>
                            <td class="text-center" style="white-space:nowrap"><button type="button" class="btn btn-xs btn-default" data-act="up"><i class="fa fa-arrow-up"></i></button> <button type="button" class="btn btn-xs btn-default" data-act="down"><i class="fa fa-arrow-down"></i></button> <button type="button" class="btn btn-xs btn-danger" data-act="drop"><i class="fa fa-trash"></i></button></td></tr>
                    @endforeach
                    </tbody></table>
            </div>
            <div class="box-footer"><button type="button" class="btn btn-default" id="addInfo"><i class="fa fa-plus"></i> Add an information line</button></div>
        </div>

        {{-- 3. registration questions --}}
        <div class="box box-default">
            <div class="box-header with-border"><h3 class="box-title">Registration form: extra questions</h3>
                <div class="ac-help">A member's name, member id and phone are filled in automatically. A guest gives a name and phone (confirmed with a code), e-mail, district and town. Add here any question you want them to answer too. <b>Required</b> = they cannot register without it. <b>Show</b> unticked = hidden in the app; answers and files already sent are kept. The bin deletes the question.</div></div>
            <div class="box-body no-padding">
                <table class="table table-bordered ac-rows" style="margin:0"><thead><tr><th>Question</th><th style="width:30%">Type</th><th style="width:75px">Required</th><th style="width:65px">Show</th><th style="width:110px"></th></tr></thead>
                    <tbody id="itemsBody">
                    @foreach ($rows as $r)
                        @include('cms.academy.question_row', ['r' => $r, 'inputs' => $inputs])
                    @endforeach
                    </tbody></table>
            </div>
            <div class="box-footer"><button type="button" class="btn btn-default" id="addQuestion"><i class="fa fa-plus"></i> Add a question</button></div>
        </div>
    </div>

    {{-- 4. settings --}}
    <div class="col-md-5">
        <div class="box box-warning">
            <div class="box-header with-border"><h3 class="box-title">Publishing and registration</h3></div>
            <div class="box-body">
                <div class="form-group"><label style="font-size:15px"><input type="checkbox" name="is_published" value="1" @if ($old('is_published', $course->is_published)) checked @endif> Published (shown in the app)</label></div>
                <div class="form-group"><label>Who can register</label>
                    <select name="audience" class="form-control">
                        <option value="all" @if ($old('audience', $course->audience) === 'all') selected @endif>Members and guests</option>
                        <option value="members" @if ($old('audience', $course->audience) === 'members') selected @endif>Members only (guests do not see the course)</option>
                    </select></div>
                <div class="form-group"><label style="font-size:15px"><input type="checkbox" name="registration_paused" value="1" @if ($old('registration_paused', $course->registration_paused)) checked @endif> Registration not open yet (dates to be decided)</label>
                    <div class="ac-help">Ticked = the course is shown but nobody can register; the app says the registration date will be announced later. Untick when the dates are ready.</div></div>
                <div class="form-group"><label>Registration opens</label>
                    <input type="datetime-local" name="registration_opens_at" class="form-control" value="{{ $old('registration_opens_at', $dt($course->registration_opens_at)) }}">
                    <div class="ac-help">Empty = open as soon as the course is published. Before it the app says when registration starts.</div></div>
                <div class="form-group"><label>Registration closes</label>
                    <input type="datetime-local" name="registration_closes_at" class="form-control" value="{{ $old('registration_closes_at', $dt($course->registration_closes_at)) }}">
                    <div class="ac-help">Empty = no closing time.</div></div>
                <div class="form-group"><label>Seats</label>
                    <input type="number" name="seats" min="1" class="form-control" value="{{ $old('seats', $course->seats) }}">
                    <div class="ac-help">Empty = no limit. When full, the app says the course is full.</div></div>
                <div class="form-group"><label>Send every registration to</label>
                    <textarea name="notify_emails" class="form-control" rows="2" placeholder="name@example.com, other@example.com">{{ $old('notify_emails', $course->notify_emails) }}</textarea>
                    <div class="ac-help">One or more e-mail addresses. Each registration is sent with the person's details and answers.</div></div>
                <div class="form-group"><label>Order in the list</label>
                    <input type="number" name="sort_order" min="0" class="form-control" value="{{ $old('sort_order', $course->sort_order ?? 0) }}">
                    <div class="ac-help">Lower numbers come first; same number = newest first.</div></div>
            </div>
            <div class="box-footer">
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save the course</button>
            </div>
        </div>
    </div>
</div>
</form>

@if ($course->exists)
<div class="row"><div class="col-md-5 col-md-offset-7">
    <form method="post" action="{{ route('admin.academy-courses.test-email', $course->id) }}">@csrf
        <button class="btn btn-default btn-block"><i class="fa fa-envelope"></i> Send a test e-mail to the addresses above (saved ones)</button></form>
</div></div>
@endif

<table style="display:none"><tbody>
    <template id="tplInfo"><tr><td><input type="text" class="form-control" dir="auto" name="info[0][label]" maxlength="191" placeholder="e.g. Trainer"></td>
        <td><input type="text" class="form-control" dir="auto" name="info[0][value]"></td>
        <td class="text-center" style="white-space:nowrap"><button type="button" class="btn btn-xs btn-default" data-act="up"><i class="fa fa-arrow-up"></i></button> <button type="button" class="btn btn-xs btn-default" data-act="down"><i class="fa fa-arrow-down"></i></button> <button type="button" class="btn btn-xs btn-danger" data-act="drop"><i class="fa fa-trash"></i></button></td></tr></template>
    <template id="tplQuestion">@include('cms.academy.question_row', ['r' => [], 'inputs' => $inputs])</template>
</tbody></table>
@endsection

@section('footer_resources')
<script>
(function () {
    function wire(body) {
        body.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-act]'); if (!b) return;
            var row = b.closest('tr'), act = b.getAttribute('data-act');
            if (act === 'up' && row.previousElementSibling) body.insertBefore(row, row.previousElementSibling);
            if (act === 'down' && row.nextElementSibling) body.insertBefore(row.nextElementSibling, row);
            if (act === 'drop') {
                var del = row.querySelector('.in-delete');
                if (!del || !row.querySelector('.in-id').value) { row.remove(); return; }
                del.value = del.value ? '' : '1'; row.style.opacity = del.value ? '.35' : '';
            }
        });
        body.addEventListener('change', function (e) { if (e.target.classList.contains('in-input')) toggle(e.target.closest('tr')); });
    }
    function toggle(row) { var s = row.querySelector('.in-input'), o = row.querySelector('.in-options'); if (s && o) o.style.display = s.value === 'dropdown' ? '' : 'none'; }
    function add(tpl, body) { var h = document.createElement('tbody'); h.innerHTML = document.getElementById(tpl).innerHTML; var r = h.querySelector('tr'); body.appendChild(r); toggle(r); var f = r.querySelector('input[type=text]'); if (f) f.focus(); }

    var info = document.getElementById('infoBody'), items = document.getElementById('itemsBody');
    wire(info); wire(items);
    Array.prototype.forEach.call(items.querySelectorAll('tr'), toggle);
    document.getElementById('addInfo').onclick = function () { add('tplInfo', info); };
    document.getElementById('addQuestion').onclick = function () { add('tplQuestion', items); };

    // the order on screen is the order saved
    document.getElementById('courseForm').addEventListener('submit', function () {
        [['info', info], ['items', items]].forEach(function (p) {
            Array.prototype.forEach.call(p[1].querySelectorAll('tr'), function (row, n) {
                Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (el) { el.name = el.name.replace(new RegExp('^' + p[0] + '\\[[^\\]]*\\]'), p[0] + '[' + n + ']'); });
            });
        });
    });
})();
</script>
@endsection
