@extends('admin/layout')
@section('title', t('radio.playlist.add'))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($back) }}">{{ icon('arrow-left', 16) }}{{ $playlist->name }}</a>
            <h1>{{ t('radio.playlist.add') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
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
            <form method="post" action="{{ url($path) }}" data-radio-bulk>
                {{ csrf() }}
                @foreach($hidden as $key => $value)
                    <input type="hidden" name="{{ sprintf('filter_%s', $key) }}" value="{{ $value }}">
                @endforeach
                <div class="grid-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col" class="rs-check"><input type="checkbox" data-select-all hidden aria-label="{{ t('radio.bulk.all') }}"></th>
                                <th scope="col">{{ t('radio.library.field.artist') }}</th>
                                <th scope="col">{{ t('radio.library.field.title') }}</th>
                                <th scope="col">{{ t('radio.library.field.type') }}</th>
                                <th scope="col">{{ t('radio.library.duration') }}</th>
                                <th scope="col">{{ t('radio.library.state_label') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $item)
                                <tr>
                                    <td class="rs-check" data-label="{{ t('radio.bulk.select') }}"><span class="cell"><input type="checkbox" name="ids[]" value="{{ $item['media']->id }}" aria-label="{{ t('radio.bulk.select_title', ['name' => $item['media']->title]) }}"></span></td>
                                    <td data-label="{{ t('radio.library.field.artist') }}"><span class="cell">{{ $item['media']->artist === '' ? '–' : $item['media']->artist }}</span></td>
                                    <td data-label="{{ t('radio.library.field.title') }}"><span class="cell">
                                        {{ $item['media']->title }}
                                        @if($item['contained'])
                                            <span class="tag tag-active">{{ t('radio.playlist.contained') }}</span>
                                        @endif
                                    </span></td>
                                    <td data-label="{{ t('radio.library.field.type') }}"><span class="cell">{{ t(sprintf('radio.library.type.%s', $item['media']->type)) }}</span></td>
                                    <td data-label="{{ t('radio.library.duration') }}"><span class="cell">{{ $item['duration'] }}</span></td>
                                    <td data-label="{{ t('radio.library.state_label') }}"><span class="cell"><span class="tag tag-{{ $item['media']->state === 'ready' ? 'active' : 'off' }}">{{ t(sprintf('radio.library.state.%s', $item['media']->state)) }}</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="rs-bulk">
                    <button class="btn btn-main">{{ t('radio.playlist.add') }}</button>
                </div>
            </form>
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
@endsection
