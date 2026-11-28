@extends($layout)

@section('content')
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title" dir="auto">{{ $poll->title }} <small>&mdash; candidate pages</small></h3>
        <a href="{{ route('admin.national-council-poll.index') }}" class="btn btn-default pull-right" style="margin-left:4px;">Back</a>
        <a href="{{ route('admin.national-council-poll.candidates-screen', $poll->id) }}" target="_blank" class="btn btn-warning pull-right" style="margin-left:4px;"><i class="fa fa-television"></i> Candidates screen</a>
    </div>
    <div class="box-body">
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <div class="alert alert-info">
            The <strong>order</strong> is only for the candidates screen (1 = first, top right). It does not change the app or the results.<br>
            <strong>How to write a candidate's text</strong>:
            <pre style="margin:8px 0 0;direction:ltr;text-align:left;">## Tab name | Big title | Small line above      (starts a new tab)
- a point
2009 - 2018 | what they did                     (a timeline row)
### 1. Box title                                (a numbered box; without "1." no number)
the text of the box, until an empty line
any other line is a normal paragraph</pre>
        </div>

        <form method="POST" action="{{ route('admin.national-council-poll.candidate-pages.update', $poll->id) }}">
            @csrf
            <button type="submit" class="btn btn-primary" style="margin-bottom:12px;">Save all</button>
            @forelse($candidates as $c)
                <div class="row" style="border-top:1px solid #eee;padding:12px 0;">
                    <div class="col-md-3" style="display:flex;gap:10px;align-items:flex-start;">
                        <img src="{{ url('/api/v2/member-photo/' . $c['id']) }}" alt="" style="width:64px;height:80px;object-fit:cover;object-position:center top;border-radius:6px;">
                        <div>
                            <strong dir="auto">{{ $c['name'] }}</strong><br>
                            <label style="font-weight:normal;margin-top:6px;">Order
                                <input type="number" min="1" max="999" name="order[{{ $c['id'] }}]" class="form-control input-sm" style="width:90px;" value="{{ old('order.' . $c['id'], $c['screen_order'] ?? $loop->iteration) }}">
                            </label>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <textarea name="content[{{ $c['id'] }}]" class="form-control" dir="rtl" rows="{{ $c['content'] !== '' ? 12 : 3 }}" placeholder="نص صفحة المرشح">{{ old('content.' . $c['id'], $c['content']) }}</textarea>
                    </div>
                </div>
            @empty
                <p class="text-center">This poll has no candidates picked from the member list.</p>
            @endforelse
            <button type="submit" class="btn btn-primary">Save all</button>
        </form>
    </div>
</div>
@endsection
