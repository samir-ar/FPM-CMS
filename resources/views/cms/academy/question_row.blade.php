@php $input = $r['input'] ?? 'text'; $active = array_key_exists('active', $r) ? !empty($r['active']) : !isset($r['label']); /* a new row starts shown; a sent row without the tick was unticked */ @endphp
<tr @if (!$active) style="background:#f5f5f5" @endif>
    <td>
        <input type="hidden" class="in-id" name="items[0][id]" value="{{ $r['id'] ?? '' }}">
        <input type="hidden" class="in-delete" name="items[0][delete]" value="">
        <input type="text" class="form-control" dir="auto" name="items[0][label]" value="{{ $r['label'] ?? '' }}" maxlength="255" placeholder="The question shown in the app">
        <input type="text" class="form-control input-sm" dir="auto" name="items[0][hint]" value="{{ $r['hint'] ?? '' }}" placeholder="Small text under the question (optional)" style="margin-top:6px">
    </td>
    <td>
        <select class="form-control in-input" name="items[0][input]">
            @foreach ($inputs as $k => $n)<option value="{{ $k }}" @if ($input === $k) selected @endif>{{ $n }}</option>@endforeach
        </select>
        <textarea class="form-control input-sm in-options" dir="auto" rows="3" name="items[0][options]" style="margin-top:6px" placeholder="The choices, one per line (at least two)">{{ $r['options'] ?? '' }}</textarea>
    </td>
    <td class="text-center"><input type="checkbox" name="items[0][required]" value="1" @if (!empty($r['required'])) checked @endif></td>
    <td class="text-center"><input type="checkbox" name="items[0][active]" value="1" @if ($active) checked @endif></td>
    <td class="text-center" style="white-space:nowrap">
        <button type="button" class="btn btn-xs btn-default" data-act="up"><i class="fa fa-arrow-up"></i></button>
        <button type="button" class="btn btn-xs btn-default" data-act="down"><i class="fa fa-arrow-down"></i></button>
        <button type="button" class="btn btn-xs btn-danger" data-act="drop" title="Remove"><i class="fa fa-trash"></i></button>
    </td>
</tr>
