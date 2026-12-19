@extends($layout)

@section('content')
<section class="content-header">
    <h1>Forms <small>questionnaires members answer in the app</small></h1>
</section>

<section class="content">
    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <p><a href="{{ route('admin.forms.create') }}" class="btn btn-primary"><i class="fa fa-plus"></i> New form</a></p>

    <div class="box box-default">
        <div class="box-body">
            <table class="table table-striped">
                <thead><tr><th>#</th><th>Title</th><th>Who gets it</th><th>Closes</th><th>Answers</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($forms as $f)
                    <tr>
                        <td>{{ $f->id }}</td>
                        <td dir="auto">{{ $f->title }} @if ($f->is_anonymous)<span class="label label-default">anonymous</span>@endif</td>
                        <td>{{ $f->audience === 'groups' ? count($f->groupIds()) . ' group(s)' : 'All members' }}</td>
                        <td>{{ $f->closes_at ? $f->closes_at->format('Y-m-d H:i') : '-' }}</td>
                        <td>{{ $counts[$f->id] ?? 0 }}</td>
                        <td>
                            @if (!$f->is_published)<span class="label label-warning">Draft</span>
                            @elseif ($f->closes_at && $f->closes_at->isPast())<span class="label label-default">Closed</span>
                            @else<span class="label label-success">Open</span>@endif
                        </td>
                        <td style="white-space:nowrap">
                            <a class="btn btn-xs btn-default" href="{{ route('admin.forms.edit', $f->id) }}">Edit</a>
                            <a class="btn btn-xs btn-default" href="{{ route('admin.forms.results', $f->id) }}">Results</a>
                            <form method="POST" action="{{ route('admin.forms.toggle', $f->id) }}" style="display:inline">@csrf
                                <button class="btn btn-xs {{ $f->is_published ? 'btn-warning' : 'btn-success' }}" type="submit">{{ $f->is_published ? 'Unpublish' : 'Publish' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.forms.duplicate', $f->id) }}" style="display:inline">@csrf
                                <button class="btn btn-xs btn-default" type="submit">Copy</button>
                            </form>
                            <form method="POST" action="{{ route('admin.forms.destroy', $f->id) }}" style="display:inline" onsubmit="return confirm('Delete this form{{ ($counts[$f->id] ?? 0) ? ' and ALL its answers' : '' }}?') && (!{{ ($counts[$f->id] ?? 0) ? 'true' : 'false' }} || (this.confirm.value = prompt('Type DELETE to confirm')) === 'DELETE');">@csrf
                                <input type="hidden" name="confirm" value="">
                                <button class="btn btn-xs btn-danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">No forms yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
