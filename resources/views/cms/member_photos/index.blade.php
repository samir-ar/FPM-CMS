@extends('layouts.cms')

{{-- "Uploaded photos" (2026-12-03): photos members uploaded in the app next to their party photo, with Approve.
     photo_status: 0 waiting, 1 approved here, 2 synced to TWH (set by the TWH developer). --}}

@section('header_resources')
    <style>
        .mp-tabs { margin-bottom: 14px; }
        .mp-tabs .btn { margin: 0 6px 6px 0; }
        .mp-grid { display: flex; flex-wrap: wrap; gap: 14px; }
        .mp-card { width: 330px; background: #fff; border: 1px solid #dde3e8; border-radius: 10px; padding: 12px; }
        .mp-card .who { font-weight: 600; font-size: 15px; margin-bottom: 2px; }
        .mp-card .id { color: #778; font-size: 12px; margin-bottom: 8px; }
        .mp-pics { display: flex; gap: 10px; }
        .mp-pic { flex: 1; text-align: center; }
        .mp-pic .lbl { font-size: 11px; color: #778; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 4px; }
        .mp-pic a, .mp-pic .none { display: block; height: 180px; border-radius: 8px; background: #f2f4f6; overflow: hidden; }
        .mp-pic img { width: 100%; height: 180px; object-fit: contain; }
        .mp-pic .none { line-height: 180px; color: #99a; font-size: 13px; }
        .mp-pic.new a { outline: 3px solid #f48d24; }
        .mp-foot { display: flex; justify-content: space-between; align-items: center; margin-top: 10px; }
        .mp-state { font-size: 12px; font-weight: 700; border-radius: 10px; padding: 3px 10px; }
        .mp-state.s0 { background: #fff3e0; color: #b25e00; }
        .mp-state.s1 { background: #e3f2fd; color: #004e7c; }
        .mp-state.s2 { background: #e6f6ee; color: #1f7a4f; }
        .mp-empty { padding: 30px; border: 2px dashed #d6dde3; border-radius: 10px; color: #778; text-align: center; }
    </style>
@endsection

@section('content')
    <div class="row"><div class="col-md-12">
        <form method="get" class="form-inline" style="margin-bottom:12px">
            <input type="hidden" name="show" value="{{ $filter }}">
            <input type="text" name="q" value="{{ $search }}" class="form-control" style="width:280px" placeholder="Member id or name">
            <button class="btn btn-default"><i class="fa fa-search"></i> Search</button>
            @if($search !== '')<a href="{{ route('admin.member-photos.index', ['show' => $filter]) }}" class="btn btn-link">Clear</a>@endif
        </form>

        <div class="mp-tabs">
            @foreach($filters as $key => $label)
                <a href="{{ route('admin.member-photos.index', array_filter(['show' => $key, 'q' => $search])) }}"
                   class="btn {{ $filter === $key ? 'btn-primary' : 'btn-default' }}">{{ $label }} <span class="badge">{{ $counts[$key] }}</span></a>
            @endforeach
        </div>

        @if($users->isEmpty())
            <div class="mp-empty">No photos here.</div>
        @else
            <div class="mp-grid">
                @foreach($users as $u)
                    @php
                        $mid = (string) $u->member_id;
                        $d = $details[$mid] ?? null;
                        $hasParty = $mid !== '' && isset($withParty[$mid]);
                        $stateText = [0 => 'Waiting', 1 => 'Approved', 2 => 'Synced to TWH'][$u->photo_status] ?? $u->photo_status;
                    @endphp
                    <div class="mp-card">
                        <div class="who" dir="auto">{{ $d->UserFullName ?? $u->name }}</div>
                        <div class="id">Member {{ $mid ?: '-' }}@if($d && $d->district) · {{ $d->district }}@endif</div>
                        <div class="mp-pics">
                            <div class="mp-pic new">
                                <div class="lbl">Uploaded in the app</div>
                                <a href="{{ route('admin.member-photos.uploaded', $u->id) }}" target="_blank" rel="noopener">
                                    <img loading="lazy" src="{{ route('admin.member-photos.uploaded', $u->id) }}" alt="uploaded photo">
                                </a>
                            </div>
                            <div class="mp-pic">
                                <div class="lbl">Party photo (FPM users)</div>
                                @if($hasParty)
                                    <a href="{{ route('admin.member-photos.party', $mid) }}" target="_blank" rel="noopener">
                                        <img loading="lazy" src="{{ route('admin.member-photos.party', $mid) }}" alt="party photo">
                                    </a>
                                @else
                                    <span class="none">No party photo</span>
                                @endif
                            </div>
                        </div>
                        <div class="mp-foot">
                            <span class="mp-state s{{ $u->photo_status }}">{{ $stateText }}</span>
                            @if((int) $u->photo_status === 0)
                                <form method="post" action="{{ route('admin.member-photos.approve', $u->id) }}"
                                      onsubmit="return confirm('Approve this photo? It will be synced to TWH.');">
                                    @csrf
                                    <button class="btn btn-success btn-sm"><i class="fa fa-check"></i> Approve</button>
                                </form>
                                <form method="post" action="{{ route('admin.member-photos.decline', $u->id) }}"
                                      onsubmit="return confirm('Decline and REMOVE this photo? The member goes back to the party photo and can upload another one.');">
                                    @csrf
                                    <button class="btn btn-danger btn-sm"><i class="fa fa-times"></i> Decline</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div style="margin-top:14px">{{ $users->links() }}</div>
        @endif
    </div></div>
@endsection
