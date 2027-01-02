@extends('admin/layout')
@section('title', t('radio.library'))
@section('content')
    <div class="head">
        <div>
            @if($others)
                <a class="back" href="{{ url('admin/radio/library') }}">{{ icon('arrow-left', 16) }}{{ t('radio.servers') }}</a>
            @endif
            <h1>{{ t('radio.library') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
        @if($problem === null)
            <div class="row">
                <a class="btn" href="{{ url(sprintf('%s/categories', $path)) }}">{{ icon('folder') }}{{ t('radio.categories') }}</a>
                @if($server->managesMedia())
                    <a class="btn btn-main" href="{{ url(sprintf('%s/upload', $path)) }}">{{ icon('plus') }}{{ t('radio.upload') }}</a>
                @endif
            </div>
        @endif
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @else
        <section class="grid panel">
            <form class="grid-tools" action="{{ url($path) }}">
                <div class="search">
                    {{ icon('search') }}<input type="search" name="q" value="{{ $filter->search }}" maxlength="200" placeholder="{{ t('radio.library.search') }}" aria-label="{{ t('radio.library.search') }}">
                </div>
                <select name="type" aria-label="{{ t('radio.library.field.type') }}" data-submit>
                    <option value="">{{ t('radio.library.all_types') }}</option>
                    @foreach($types as $type)
                        <option value="{{ $type }}"@if($type === $filter->type) selected@endif>{{ t(sprintf('radio.library.type.%s', $type)) }}</option>
                    @endforeach
                </select>
                <select name="state" aria-label="{{ t('radio.library.state_label') }}" data-submit>
                    <option value="">{{ t('radio.library.all_states') }}</option>
                    @foreach($states as $state)
                        <option value="{{ $state }}"@if($state === $filter->state) selected@endif>{{ t(sprintf('radio.library.state.%s', $state)) }}</option>
                    @endforeach
                </select>
                @if($categories !== [])
                    <select name="category" aria-label="{{ t('radio.library.categories') }}" data-submit>
                        <option value="">{{ t('radio.library.all_categories') }}</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}"@if($category->id === $filter->category) selected@endif>{{ $category->name }}</option>
                        @endforeach
                    </select>
                @endif
                <button class="btn">{{ t('grid.apply') }}</button>
            </form>
            @if($items === [])
                <p class="empty">{{ t('radio.library.none') }}</p>
            @else
                @if($actions !== [])
                    <form method="post" action="{{ url(sprintf('%s/bulk', $path)) }}" data-radio-bulk>
                    {{ csrf() }}
                    @foreach($hidden as $key => $value)
                        <input type="hidden" name="{{ sprintf('filter_%s', $key) }}" value="{{ $value }}">
                    @endforeach
                @endif
                <div class="grid-scroll">
                    <table>
                        <thead>
                            <tr>
                                @if($actions !== [])
                                    <th scope="col" class="rs-check"><input type="checkbox" data-select-all hidden aria-label="{{ t('radio.bulk.all') }}"></th>
                                @endif
                                <th scope="col">{{ t('radio.library.field.artist') }}</th>
                                <th scope="col">{{ t('radio.library.field.title') }}</th>
                                <th scope="col">{{ t('radio.library.field.album') }}</th>
                                <th scope="col">{{ t('radio.library.field.type') }}</th>
                                <th scope="col">{{ t('radio.library.duration') }}</th>
                                <th scope="col">{{ t('radio.library.categories') }}</th>
                                <th scope="col">{{ t('radio.library.rotation') }}</th>
                                <th scope="col">{{ t('radio.library.state_label') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $item)
                                <tr>
                                    @if($actions !== [])
                                        <td class="rs-check" data-label="{{ t('radio.bulk.select') }}"><span class="cell"><input type="checkbox" name="ids[]" value="{{ $item['media']->id }}" aria-label="{{ t('radio.bulk.select_title', ['name' => $item['media']->title]) }}"></span></td>
                                    @endif
                                    <td data-label="{{ t('radio.library.field.artist') }}"><span class="cell">{{ $item['media']->artist === '' ? '–' : $item['media']->artist }}</span></td>
                                    <td data-label="{{ t('radio.library.field.title') }}"><span class="cell"><a href="{{ url(sprintf('%s/title/%s', $path, $item['media']->id)) }}">{{ $item['media']->title }}</a></span></td>
                                    <td data-label="{{ t('radio.library.field.album') }}"><span class="cell">{{ $item['media']->album === '' ? '–' : $item['media']->album }}</span></td>
                                    <td data-label="{{ t('radio.library.field.type') }}"><span class="cell">{{ t(sprintf('radio.library.type.%s', $item['media']->type)) }}</span></td>
                                    <td data-label="{{ t('radio.library.duration') }}"><span class="cell">{{ $item['duration'] }}</span></td>
                                    <td data-label="{{ t('radio.library.categories') }}"><span class="cell">{{ $item['categories'] === [] ? '–' : implode(', ', $item['categories']) }}</span></td>
                                    <td data-label="{{ t('radio.library.rotation') }}"><span class="cell">{{ $item['media']->type === 'music' ? t(sprintf('radio.rotation.level.%s', $item['media']->rotationLevel->value)) : '–' }}</span></td>
                                    <td data-label="{{ t('radio.library.state_label') }}"><span class="cell"><span class="tag tag-{{ $item['media']->state === 'ready' ? 'active' : 'off' }}">{{ t(sprintf('radio.library.state.%s', $item['media']->state)) }}</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($actions !== [])
                        <div class="grid-tools">
                            <select name="action" required aria-label="{{ t('radio.bulk.action') }}">
                                <option value="">{{ t('radio.bulk.action') }}</option>
                                @foreach($actions as $action)
                                    <option value="{{ $action->value }}">{{ t(sprintf('radio.bulk.action.%s', $action->value)) }}</option>
                                @endforeach
                            </select>
                            <button class="btn">{{ t('radio.bulk.next') }}</button>
                        </div>
                    </form>
                @endif
            @endif
            <div class="grid-foot">
                <span class="muted">{{ t('grid.total', ['n' => $total]) }}</span>
                @if($pages > 1)
                    <nav class="pages" aria-label="{{ t('pages') }}">
                        @if($filter->page > 1)
                            <a href="{{ url($path, $filter->query($filter->page - 1)) }}">{{ t('radio.library.previous') }}</a>
                        @endif
                        <span>{{ t('radio.library.page', ['page' => $filter->page, 'pages' => $pages]) }}</span>
                        @if($filter->page < $pages)
                            <a href="{{ url($path, $filter->query($filter->page + 1)) }}">{{ t('radio.library.next') }}</a>
                        @endif
                    </nav>
                @endif
            </div>
        </section>
    @endif
@endsection
