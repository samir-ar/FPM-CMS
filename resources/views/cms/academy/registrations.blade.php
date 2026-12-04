@extends('layouts.cms')

@section('content')
@php $questions = $course->formItems; @endphp
<div class="row"><div class="col-md-12">
    <p>
        <a href="{{ route('admin.academy-courses.index') }}" class="btn btn-default"><i class="fa fa-arrow-left"></i> Courses</a>
        <a href="{{ route('admin.academy-registrations.export', $course->id) }}" class="btn btn-success"><i class="fa fa-file-excel-o"></i> Download (Excel)</a>
        <span class="text-muted" style="margin-left:10px">{{ $rows->total() }} registered{{ $course->seats ? ' of ' . $course->seats . ' seats' : '' }}</span>
    </p>
    <div class="box box-primary"><div class="box-body table-responsive no-padding">
        <table class="table table-bordered table-striped" style="margin:0">
            <thead><tr><th>#</th><th>Date</th><th>Name</th><th>Who</th><th>Phone</th><th>E-mail</th><th>District / town</th>
                @foreach ($questions as $q)<th dir="auto">{{ $q->label }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php $answers = collect($r->answers())->keyBy('key'); $files = collect($r->files())->keyBy('key'); @endphp
                <tr>
                    <td>{{ $r->id }}</td>
                    <td style="white-space:nowrap">{{ $r->created_at }}</td>
                    <td dir="auto">{{ $r->name }}</td>
                    <td>{{ $r->is_guest ? 'Guest' : 'Member ' . $r->member_id }}</td>
                    <td dir="ltr">{{ $r->phone }}</td>
                    <td>{{ $r->email }}</td>
                    <td dir="auto">{{ trim($r->district . ' / ' . $r->town, ' /') }}</td>
                    @foreach ($questions as $q)
                        <td dir="auto" style="white-space:pre-line">@if ($q->input === 'file')
                                @if ($files->has($q->key))<a href="{{ route('admin.academy-registrations.file', [$r->id, $q->key]) }}"><i class="fa fa-paperclip"></i> {{ $files[$q->key]['name'] }}</a>@endif
                            @else{{ $answers[$q->key]['value'] ?? '' }}@endif</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ 7 + $questions->count() }}" class="text-center text-muted" style="padding:30px">Nobody registered yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
    {{ $rows->links() }}
</div></div>
@endsection
