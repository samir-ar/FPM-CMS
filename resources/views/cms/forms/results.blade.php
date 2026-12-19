@extends($layout)

@section('content')
<section class="content-header">
    <h1>{{ $form->title }} <small>results</small></h1>
</section>

<section class="content">
    <p>
        <a href="{{ route('admin.forms.index') }}" class="btn btn-default">Back to the list</a>
        <a href="{{ route('admin.forms.export', $form->id) }}" class="btn btn-success"><i class="fa fa-file-excel-o"></i> Download Excel</a>
        <span style="margin-left:12px"><b>{{ $total }}</b> answer sheet(s) @if ($form->is_anonymous)<span class="label label-default">anonymous: no names are kept</span>@endif</span>
    </p>

    @foreach ($rows as $i => $r)
        @php $q = $r['q']; @endphp
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title" dir="auto">{{ $i + 1 }}. {{ $q->label }}</h3>
                <span class="text-muted" style="margin-left:8px">{{ \App\V2\AppForm::TYPES[$q->type] }} · answered by {{ $r['answered'] }} of {{ $total }}</span>
            </div>
            <div class="box-body">
                @if ($q->isChoice())
                    @foreach ($r['options'] as $o)
                        @php $pct = $total ? round($o['count'] * 100 / $total) : 0; @endphp
                        <div style="margin-bottom:8px">
                            <div dir="auto">{{ $o['label'] }} <b>{{ $o['count'] }}</b> <span class="text-muted">({{ $pct }}%)</span></div>
                            <div class="progress" style="height:10px;margin:2px 0"><div class="progress-bar progress-bar-primary" style="width: {{ $pct }}%"></div></div>
                            @foreach ($o['texts'] as $t)<div class="text-muted" dir="auto" style="margin-left:16px">- {{ $t }}</div>@endforeach
                        </div>
                    @endforeach
                @elseif ($q->type === 'number')
                    @if ($r['stats'])
                        Average <b>{{ $r['stats']['avg'] }}</b> · lowest <b>{{ $r['stats']['min'] }}</b> · highest <b>{{ $r['stats']['max'] }}</b>
                    @else<span class="text-muted">No answers yet.</span>@endif
                @else
                    @forelse (array_slice($r['texts'], 0, 200) as $t)
                        <div dir="auto" style="padding:6px 0;border-bottom:1px solid #eee">{{ $t }}</div>
                    @empty<span class="text-muted">No answers yet.</span>@endforelse
                    @if (count($r['texts']) > 200)<p class="text-muted">Showing 200 of {{ count($r['texts']) }}: the Excel file has all of them.</p>@endif
                @endif
            </div>
        </div>
    @endforeach
</section>
@endsection
