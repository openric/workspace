{{-- OpenRiC Workspace - explore the published RiC-O graph with Sparnatural, without writing SPARQL (roadmap phase 16e). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@section('title', __('Explore the graph'))
@section('content')
    <h1 class="title">{{ __('Explore the graph') }}</h1>
    <p>{{ __('Ask how the published records, people, organisations, places and activities are linked. Choose what you look for, then what it is linked to, and press Search. The eye beside a choice shows or hides it in the answer.') }}</p>
    @if(! $configured)
        <p class="meta">{{ __('The graph is not yet open on this installation.') }}</p>
    @else
        <link rel="stylesheet" href="{{ asset('vendor/sparnatural/14.0.0/sparnatural.css') }}">
        <style>
            /* Sparnatural in the Workspace's colours. It draws dark on light only, so it stays light in a dark theme. */
            #sparnatural, #sparnatural .Sparnatural { --primary-color-main: #1f5fa8; --primary-color-important: #0f3d73; --primary-color-medium: #c9dbf0; --primary-color-light: #e8eef7;
                --secondary-color-main: #dbe4ee; --secondary-color-important: #1f5fa8; --secondary-color-light: #eef3f9; --ternary-color-main: #1f5fa8; --ternary-color-light: #c9dbf0; --default-text-color: #334155; }
            #sparnatural { display: block; color-scheme: light; color: #0f172a; border: 1px solid var(--line); border-radius: 12px; background: #f5f8fc; }
            #sparnatural .builder-section { background: transparent !important; }
            button.chip { margin: 0; box-shadow: none; }
            button.chip:hover { background: var(--tint); color: var(--accent-h); }
            /* The Workspace's own buttons run and clear the question; the answer has its own columns. */
            #sparnatural .submitSection, #sparnatural .variablesSelection, #sparnatural .reset-wrapper { display: none; }
            /* An open list hangs below its field, over nothing else. */
            #sparnatural:has(.ClassTypeId.focus, .ObjectPropertyTypeId.focus) .builder-section { padding-bottom: 23rem; }
            #explore-results table { width: 100%; }
            @@media (max-width: 40rem) { #sparnatural .builder-section { padding-left: .75rem; padding-right: .75rem; } }
        </style>
        @if($examples)
            <p class="meta" id="explore-examples" style="margin-bottom: .4rem">{{ __('Or start from a question:') }}</p>
            <div class="actions" style="margin-top: 0" role="group" aria-labelledby="explore-examples">
                @foreach($examples as $example)<button type="button" class="chip" data-query="{{ $example['query'] }}">{{ __($example['question']) }}</button>@endforeach
            </div>
        @endif
        <spar-natural id="sparnatural" src="{{ route('sparnatural.config') }}" endpoint="{{ route('sparql') }}" lang="{{ app()->getLocale() === 'af' ? 'en' : app()->getLocale() }}" distinct="true" limit="100"></spar-natural>
        <div class="actions">
            <button type="button" class="button" id="explore-run">{{ __('Search') }}</button>
            <button type="button" class="button-secondary" id="explore-clear">{{ __('Start again') }}</button>
        </div>
        <p id="explore-status" aria-live="polite" class="meta"></p>
        <div id="explore-results"></div>
        <p class="meta">{!! __('Sparnatural writes the SPARQL query; the same query can be sent to :url.', ['url' => '<code>'.e(route('sparql')).'</code>']) !!}</p>
        <script src="{{ asset('vendor/sparnatural/14.0.0/sparnatural.js') }}"></script>
        <script>
            // Each query Sparnatural builds is sent to the endpoint and its answer shown as a table of names that link.
            (function () {
                const element = document.getElementById('sparnatural');
                const results = document.getElementById('explore-results');
                const status = document.getElementById('explore-status');
                const kinds = @json($kinds), language = @json(app()->getLocale()), limit = 100;
                const names = ['https://www.ica.org/standards/RiC/ontology#title', 'https://www.ica.org/standards/RiC/ontology#name', 'http://www.w3.org/2000/01/rdf-schema#label'];
                let latest = 0;
                // Sparnatural writes its query in the configuration's own names (a shape, a property shape); expandSparql gives
                // the RiC-O classes and properties the graph is in (sh:targetClass, sh:path), else nothing would ever match.
                element.addEventListener('queryUpdated', function (event) { element.dataset.query = element.expandSparql(event.detail.queryString); });

                function ask(query) {
                    return fetch(@json(route('sparql')), {method: 'POST', headers: {'Accept': 'application/sparql-results+json', 'Content-Type': 'application/x-www-form-urlencoded'},
                        body: 'query=' + encodeURIComponent(query)}).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); });
                }

                // The name of each entity answered, in the reader's language where it has one.
                function label(bindings) {
                    const iris = new Set();
                    bindings.forEach(function (b) { Object.values(b).forEach(function (t) { if (t.type === 'uri' && /^https?:[^\s<>"{}|\\^`]+$/.test(t.value)) { iris.add(t.value); } }); });
                    if (!iris.size) { return Promise.resolve({}); }
                    return ask('SELECT ?s ?l WHERE { VALUES ?s { ' + [...iris].map(function (i) { return '<' + i + '>'; }).join(' ') + ' } VALUES ?p { ' + names.map(function (n) { return '<' + n + '>'; }).join(' ') + ' } ?s ?p ?l }')
                        .then(function (data) {
                            const found = {};
                            data.results.bindings.forEach(function (b) { if (!found[b.s.value] || b.l['xml:lang'] === language) { found[b.s.value] = b.l.value; } });
                            return found;
                        }).catch(function () { return {}; });
                }

                function run(query) {
                    const mine = ++latest;
                    results.replaceChildren();
                    status.textContent = @json(__('Searching...'));
                    ask(query).then(function (data) {
                        return label(data.results.bindings).then(function (found) { if (mine === latest) { show(data, found); } });
                    }).catch(function () { if (mine === latest) { status.textContent = @json(__('The query could not be answered.')); } });
                }

                function show(data, found) {
                    // The name Sparnatural asks for beside each entity is the entity's link, not a column of its own.
                    const vars = data.head.vars.filter(function (v) { return !(v.endsWith('_label') && data.head.vars.includes(v.slice(0, -6))); });
                    const rows = new Map();
                    data.results.bindings.forEach(function (b) { rows.set(JSON.stringify(vars.map(function (v) { return b[v] ? b[v].value : ''; })), b); });
                    if (!rows.size) { status.textContent = @json(__('Nothing published answers this question.')); return; }
                    status.textContent = data.results.bindings.length >= limit ? @json(__('The first answers are shown: there may be more.')) : @json(__('Answers found: :count', ['count' => '%n'])).replace('%n', rows.size);
                    const table = document.createElement('table');
                    const head = table.createTHead().insertRow();
                    vars.forEach(function (v) {
                        const th = document.createElement('th'), kind = v.replace(/_\d+$/, '');
                        th.scope = 'col';
                        th.textContent = kinds[kind] || kind.replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase();
                        th.textContent = th.textContent.charAt(0).toUpperCase() + th.textContent.slice(1);
                        head.appendChild(th);
                    });
                    const body = table.createTBody();
                    rows.forEach(function (b) {
                        const row = body.insertRow();
                        vars.forEach(function (v) {
                            const cell = row.insertCell(), term = b[v];
                            if (!term) { return; }
                            const text = found[term.value] || (b[v + '_label'] && b[v + '_label'].value) || term.value;
                            if (term.type === 'uri' && /^https?:/.test(term.value)) { const a = document.createElement('a'); a.href = term.value; a.textContent = text; cell.appendChild(a); }
                            else { cell.textContent = text; }
                        });
                    });
                    results.replaceChildren(table);
                    // The builder fills the screen while its list is open: the answer is brought into view.
                    status.scrollIntoView({block: 'center'});
                }

                function search() {
                    if (element.dataset.query) { run(element.dataset.query); } else { status.textContent = @json(__('Choose what you look for and what it is linked to first.')); }
                }
                element.addEventListener('submit', search);
                document.getElementById('explore-run').addEventListener('click', search);
                document.getElementById('explore-clear').addEventListener('click', function () {
                    latest++;
                    element.clear();
                    delete element.dataset.query;
                    results.replaceChildren();
                    status.textContent = '';
                });
                document.querySelectorAll('button[data-query]').forEach(function (b) { b.addEventListener('click', function () { run(b.dataset.query); }); });
            })();
        </script>
    @endif
@endsection
