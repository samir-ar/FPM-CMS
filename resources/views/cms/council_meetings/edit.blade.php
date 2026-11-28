@extends($layout)

@section('content')
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Edit meeting #{{ $meeting->id }}</h3>
    </div>
    <div class="box-body">
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('admin.council-meetings.update', $meeting->id) }}" style="max-width:560px;">
            @csrf
            @method('PUT')
            <div class="form-group">
                <label>Meeting title</label>
                <input type="text" name="title" class="form-control" dir="auto" required value="{{ old('title', $meeting->title) }}">
            </div>
            <div class="form-group">
                <label>Date</label>
                <input type="date" name="meeting_date" class="form-control" value="{{ old('meeting_date', optional($meeting->meeting_date)->format('Y-m-d')) }}">
            </div>
            <div class="form-group">
                <label>Quorum needed for this meeting</label>
                <div class="radio" style="margin-top:0;"><label><input type="radio" name="quorum_type" value="majority" @if(old('quorum_type', $meeting->quorumType()) === 'majority') checked @endif> Half + 1 (<strong>{{ $meeting->quorum_majority }}</strong>)</label></div>
                <div class="radio"><label><input type="radio" name="quorum_type" value="two_thirds" @if(old('quorum_type', $meeting->quorumType()) === 'two_thirds') checked @endif> Two-thirds (<strong>{{ $meeting->quorum_two_thirds }}</strong>)</label></div>
                <p class="help-block">The live attendance board shows only the one you choose here.</p>
            </div>
            <div class="alert alert-info">
                Attendance already recorded and the meeting's members ({{ $meeting->member_count }}) and total weight ({{ $meeting->total_weight }}) stay as they are.
            </div>
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="{{ route('admin.council-meetings.index') }}" class="btn btn-default">Cancel</a>
        </form>
    </div>
</div>
@endsection
