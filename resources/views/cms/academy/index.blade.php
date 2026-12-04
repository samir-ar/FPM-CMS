@extends('layouts.cms')

@section('content')
<div class="row"><div class="col-md-12">
    <p>
        <a href="{{ route('admin.academy-courses.create') }}" class="btn btn-primary"><i class="fa fa-plus"></i> Add a course</a>
        <span class="text-muted" style="margin-left:10px">Published courses show in the app under Connect &gt; FPM Academy, in the order below (lower number first).</span>
    </p>
    <div class="box box-primary"><div class="box-body no-padding">
        <table class="table table-bordered table-striped" style="margin:0">
            <thead><tr><th style="width:110px">Brochure</th><th>Course</th><th style="width:120px">Shown in app</th><th style="width:220px">Registration</th><th style="width:130px">Registered</th><th style="width:70px">Order</th><th style="width:230px"></th></tr></thead>
            <tbody>
            @forelse ($courses as $c)
                @php $state = $c->state($c->registrations_count); @endphp
                <tr>
                    <td>@if ($c->image_path)<img src="{{ route('admin.academy-courses.file', [$c->id, 'image']) }}" style="width:96px;height:64px;object-fit:cover;border-radius:4px">@endif</td>
                    <td><b dir="auto">{{ $c->title }}</b><br><small class="text-muted" dir="auto">{{ $c->summary }}</small></td>
                    <td>{!! $c->is_published ? '<span class="label label-success">Published</span>' : '<span class="label label-default">Not published</span>' !!}
                        @if ($c->audience === 'members')<br><small class="text-muted">members only</small>@endif</td>
                    <td>
                        <span class="label label-{{ ['open' => 'success', 'upcoming' => 'info', 'closed' => 'danger', 'full' => 'warning'][$state] }}">{{ ['open' => 'Open', 'upcoming' => 'Not open yet', 'closed' => 'Closed', 'full' => 'Full'][$state] }}</span><br>
                        <small class="text-muted">{{ $c->registration_opens_at ? 'from ' . $c->registration_opens_at->format('Y-m-d H:i') : 'from publishing' }}<br>{{ $c->registration_closes_at ? 'until ' . $c->registration_closes_at->format('Y-m-d H:i') : 'no closing time' }}</small>
                    </td>
                    <td>{{ $c->registrations_count }}{{ $c->seats ? ' / ' . $c->seats . ' seats' : '' }}</td>
                    <td>{{ $c->sort_order }}</td>
                    <td>
                        <a href="{{ route('admin.academy-courses.edit', $c->id) }}" class="btn btn-xs btn-primary">Edit</a>
                        <a href="{{ route('admin.academy-registrations.index', $c->id) }}" class="btn btn-xs btn-default">Registrations</a>
                        <form method="post" action="{{ route('admin.academy-courses.destroy', $c->id) }}" style="display:inline" onsubmit="return confirm('Delete this course? It disappears from the app. Its registrations are kept.');">
                            @csrf
                            <button class="btn btn-xs btn-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted" style="padding:30px">No course yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection
