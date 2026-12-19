@extends($layout)

@section('content')
<section class="content-header">
    <h1>{{ $form->exists ? 'Edit form' : 'New form' }} <small><a href="{{ route('admin.forms.index') }}">back to the list</a></small></h1>
</section>

<section class="content">
    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @if ($locked)
        <div class="alert alert-warning">This form already has answers, so its questions can no longer change (the answers would stop matching). You can still change the title, the texts, who gets it and the closing date. To change the questions, use <b>Copy</b> on the list and edit the copy.</div>
    @endif

    <form method="POST" id="form-builder" action="{{ $form->exists ? route('admin.forms.update', $form->id) : route('admin.forms.store') }}">
        @csrf
        <div class="box box-primary">
            <div class="box-header with-border"><h3 class="box-title">Form</h3></div>
            <div class="box-body">
                <div class="form-group">
                    <label>Title *</label>
                    <input type="text" name="title" class="form-control" dir="auto" maxlength="191" value="{{ old('title', $form->title) }}" required>
                </div>
                <div class="form-group">
                    <label>Introduction (shown above the first question)</label>
                    <textarea name="description" class="form-control" rows="3" dir="auto">{{ old('description', $form->description) }}</textarea>
                </div>
                <div class="form-group">
                    <label>Thank-you message (shown after sending)</label>
                    <input type="text" name="thank_you" class="form-control" dir="auto" maxlength="1000" value="{{ old('thank_you', $form->thank_you) }}" placeholder="شكراً، تم استلام إجاباتك">
                </div>
                <div class="form-group">
                    <label>Who gets this form</label>
                    <div>
                        <label style="font-weight:normal"><input type="radio" name="audience" value="all" @if (old('audience', $form->audience) !== 'groups') checked @endif> All members</label>
                        &nbsp;&nbsp;
                        <label style="font-weight:normal"><input type="radio" name="audience" value="groups" @if (old('audience', $form->audience) === 'groups') checked @endif> Only these groups</label>
                    </div>
                    <select name="groups[]" id="audience-groups" class="form-control select2" multiple style="width:100%;margin-top:6px" data-placeholder="Choose groups">
                        @foreach ($groups as $gid => $gname)
                            <option value="{{ $gid }}" @if (in_array($gid, (array) old('groups', $selectedGroups))) selected @endif>{{ $gname }}</option>
                        @endforeach
                    </select>
                    <p class="help-block">Only signed-in members see forms. Guests never do.</p>
                </div>
                <div class="form-group">
                    <label style="font-weight:normal"><input type="checkbox" name="is_anonymous" value="1" @if (old('is_anonymous', $form->is_anonymous)) checked @endif @if ($locked) disabled @endif> Anonymous: the answers are saved WITHOUT the member's name or number (the server only remembers that this member already answered, so nobody answers twice).</label>
                </div>
                <div class="form-group" style="max-width:300px">
                    <label>Closes on (optional)</label>
                    <input type="datetime-local" name="closes_at" class="form-control" value="{{ old('closes_at', $form->closes_at ? $form->closes_at->format('Y-m-d\TH:i') : '') }}">
                </div>
                <p class="text-muted">Every member can answer a form once. A new form starts as a <b>draft</b>: nobody sees it until you press Publish on the list.</p>
            </div>
        </div>

        <input type="hidden" name="structure" id="structure-input">

        @if ($locked)
            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">Questions (read only)</h3></div>
                <div class="box-body">
                    @foreach ($structure['sections'] as $si => $s)
                        <h4>Section {{ $si + 1 }} @if ($s['title'])<small dir="auto">{{ $s['title'] }}</small>@endif</h4>
                        <ol>
                            @foreach ($s['questions'] as $q)
                                <li dir="auto">{{ $q['label'] }} <span class="text-muted">({{ $types[$q['type']] }}{{ $q['required'] ? ', required' : '' }})</span></li>
                            @endforeach
                        </ol>
                    @endforeach
                </div>
            </div>
        @else
            <div id="builder"></div>
            <p><button type="button" class="btn btn-default" id="add-section"><i class="fa fa-plus"></i> Add a section (a new page)</button></p>
        @endif

        <p><button type="submit" class="btn btn-primary btn-lg">Save</button></p>
    </form>
</section>
@endsection

@section('footer_resources')
@if (!$locked)
<script>
(function () {
    var TYPES = @json($types);
    var S = @json($structure);
    var counter = 0;
    S.sections.forEach(function (s) { var n = parseInt(String(s.key).replace('s', ''), 10); if (n >= counter) counter = n + 1; });
    if (!S.sections.length) { S.sections.push(newSection()); }

    function newSection() { return { key: 's' + (counter++), title: '', description: '', next_type: 'next', next_key: null, questions: [newQuestion()] }; }
    function newQuestion() { return { type: 'single', label: '', help: '', required: false, max_choices: null, min: '', max: '', options: [newOption(), newOption()] }; }
    function newOption() { return { label: '', allows_text: false, goto_type: 'default', goto_key: null }; }

    function h(tag, attrs, kids) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'class') e.className = attrs[k];
            else if (k === 'text') e.textContent = attrs[k];
            else if (k.indexOf('on') === 0) e.addEventListener(k.slice(2), attrs[k]);
            else if (attrs[k] === true) e.setAttribute(k, k);
            else if (attrs[k] !== false && attrs[k] !== null && attrs[k] !== undefined) e.setAttribute(k, attrs[k]);
        });
        (kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
        return e;
    }
    function input(obj, key, attrs, rerender) {
        var el = h('input', Object.assign({ class: 'form-control', value: obj[key] == null ? '' : obj[key] }, attrs || {}));
        el.addEventListener('input', function () { obj[key] = el.value; if (rerender) render(); });
        return el;
    }
    function check(obj, key, label) {
        var el = h('input', { type: 'checkbox' });
        el.checked = !!obj[key];
        el.addEventListener('change', function () { obj[key] = el.checked; render(); });
        return h('label', { style: 'font-weight:normal;margin-right:14px' }, [el, ' ' + label]);
    }
    function move(arr, i, d) { var j = i + d; if (j < 0 || j >= arr.length) return; var t = arr[i]; arr[i] = arr[j]; arr[j] = t; render(); }
    function btn(text, cls, fn) { return h('button', { type: 'button', class: 'btn btn-xs ' + cls, text: text, onclick: fn }); }

    // the jump selector: "keep going" / "go to section N" (only LATER sections) / "send the form"
    function jump(typeObj, typeKey, keyKey, si, labelDefault, defType) {
        var sel = h('select', { class: 'form-control input-sm', style: 'width:auto;display:inline-block' });
        function add(v, t) { var o = h('option', { value: v, text: t }); sel.appendChild(o); }
        add('default', labelDefault);
        S.sections.forEach(function (t, ti) { if (ti > si) add('section:' + t.key, 'Go to section ' + (ti + 1) + (t.title ? ' - ' + t.title : '')); });
        add('submit', 'Send the form');
        var cur = typeObj[typeKey] === 'section' ? 'section:' + typeObj[keyKey] : (typeObj[typeKey] === defType ? 'default' : typeObj[typeKey]);
        var valid = Array.prototype.some.call(sel.options, function (o) { return o.value === cur; });
        if (!valid) { add(cur, 'WARNING: this section is no longer after this one - choose again'); sel.style.borderColor = 'red'; }
        sel.value = cur;
        sel.addEventListener('change', function () {
            var v = sel.value;
            if (v.indexOf('section:') === 0) { typeObj[typeKey] = 'section'; typeObj[keyKey] = v.slice(8); }
            else { typeObj[typeKey] = (v === 'default' ? defType : v); typeObj[keyKey] = null; }
        });
        return sel;
    }

    function renderQuestion(s, si, q, qi) {
        var isChoice = q.type === 'single' || q.type === 'multiple';
        var typeSel = h('select', { class: 'form-control input-sm', style: 'width:auto;display:inline-block' });
        Object.keys(TYPES).forEach(function (k) { typeSel.appendChild(h('option', { value: k, text: TYPES[k] })); });
        typeSel.value = q.type;
        typeSel.addEventListener('change', function () {
            q.type = typeSel.value;
            if ((q.type === 'single' || q.type === 'multiple') && !q.options.length) q.options = [newOption(), newOption()];
            if (q.type === 'multiple') q.options.forEach(function (o) { o.goto_type = 'default'; o.goto_key = null; });
            render();
        });

        var box = h('div', { class: 'well well-sm', style: 'background:#fff;margin-bottom:10px' }, [
            h('div', { style: 'margin-bottom:6px' }, [
                h('b', { text: 'Question ' + (qi + 1) + '  ' }), typeSel, ' ',
                check(q, 'required', 'Required'),
                btn('↑', 'btn-default', function () { move(s.questions, qi, -1); }), ' ',
                btn('↓', 'btn-default', function () { move(s.questions, qi, 1); }), ' ',
                btn('Delete', 'btn-danger', function () { s.questions.splice(qi, 1); render(); })
            ]),
            input(q, 'label', { dir: 'auto', placeholder: 'The question *' }),
            h('div', { style: 'height:6px' }),
            input(q, 'help', { dir: 'auto', placeholder: 'Small hint under the question (optional)' })
        ]);

        if (isChoice) {
            var list = h('div', { style: 'margin-top:8px' });
            q.options.forEach(function (o, oi) {
                var row = h('div', { style: 'display:flex;gap:6px;align-items:center;margin-bottom:4px;flex-wrap:wrap' }, [
                    h('span', { text: (q.type === 'single' ? '○' : '☐') }),
                    h('div', { style: 'flex:1;min-width:200px' }, [input(o, 'label', { dir: 'auto', placeholder: 'Answer ' + (oi + 1) })]),
                    check(o, 'allows_text', 'lets the member write his own text')
                ]);
                if (q.type === 'single') {
                    row.appendChild(h('span', { text: 'then' }));
                    row.appendChild(jump(o, 'goto_type', 'goto_key', si, 'continue normally', 'default'));
                }
                row.appendChild(btn('✕', 'btn-default', function () { q.options.splice(oi, 1); render(); }));
                list.appendChild(row);
            });
            list.appendChild(btn('+ Add an answer', 'btn-default', function () { q.options.push(newOption()); render(); }));
            box.appendChild(list);
            if (q.type === 'multiple') {
                box.appendChild(h('div', { style: 'margin-top:8px;max-width:260px' }, [
                    h('label', { text: 'At most how many answers? (empty = any number)' }),
                    input(q, 'max_choices', { type: 'number', min: '1' })
                ]));
            }
        } else if (q.type === 'number') {
            box.appendChild(h('div', { style: 'display:flex;gap:10px;margin-top:8px;max-width:420px' }, [
                h('div', {}, [h('label', { text: 'Lowest allowed (optional)' }), input(q, 'min', { type: 'number', step: 'any' })]),
                h('div', {}, [h('label', { text: 'Highest allowed (optional)' }), input(q, 'max', { type: 'number', step: 'any' })])
            ]));
        }
        return box;
    }

    function renderSection(s, si) {
        var card = h('div', { class: 'box box-default' }, [
            h('div', { class: 'box-header with-border' }, [
                h('h3', { class: 'box-title', text: 'Section ' + (si + 1) + ' (one page in the app)' }),
                h('div', { class: 'pull-right' }, [
                    btn('↑', 'btn-default', function () { move(S.sections, si, -1); }), ' ',
                    btn('↓', 'btn-default', function () { move(S.sections, si, 1); }), ' ',
                    S.sections.length > 1 ? btn('Delete section', 'btn-danger', function () { if (confirm('Delete this section and its questions?')) { S.sections.splice(si, 1); render(); } }) : null
                ])
            ]),
            h('div', { class: 'box-body' }, [
                input(s, 'title', { dir: 'auto', placeholder: 'Section title (optional)' }),
                h('div', { style: 'height:6px' }),
                input(s, 'description', { dir: 'auto', placeholder: 'Text under the title (optional)' }),
                h('div', { style: 'height:12px' })
            ])
        ]);
        var body = card.querySelector('.box-body');
        s.questions.forEach(function (q, qi) { body.appendChild(renderQuestion(s, si, q, qi)); });
        body.appendChild(btn('+ Add a question', 'btn-primary', function () { s.questions.push(newQuestion()); render(); }));
        body.appendChild(h('div', { style: 'margin-top:12px;padding-top:10px;border-top:1px solid #eee' }, [
            h('b', { text: 'After this section: ' }),
            jump(s, 'next_type', 'next_key', si, 'go to the next section', 'next'),
            h('span', { class: 'text-muted', text: '  (an answer above can override this)' })
        ]));
        return card;
    }

    function render() {
        var root = document.getElementById('builder');
        root.innerHTML = '';
        S.sections.forEach(function (s, si) { root.appendChild(renderSection(s, si)); });
    }

    document.getElementById('add-section').addEventListener('click', function () { S.sections.push(newSection()); render(); });
    document.getElementById('form-builder').addEventListener('submit', function () {
        document.getElementById('structure-input').value = JSON.stringify(S);
    });
    render();
})();
</script>
@endif
@endsection
