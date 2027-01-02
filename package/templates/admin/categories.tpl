@extends('admin/layout')
@section('title', t('radio.categories'))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($library) }}">{{ icon('arrow-left', 16) }}{{ t('radio.library') }}</a>
            <h1>{{ t('radio.categories') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @else
        <section class="grid panel">
            @if($categories === [])
                <p class="empty">{{ t('radio.category.none') }}</p>
            @else
                <div class="grid-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('radio.category.name') }}</th>
                                <th scope="col">{{ t('radio.category.count') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($categories as $category)
                                <tr>
                                    <td data-label="{{ t('radio.category.name') }}"><span class="cell">
                                        @if($writes)
                                            <a href="{{ url(sprintf('%s/%s', $path, $category->id)) }}">{{ $category->name }}</a>
                                        @else
                                            {{ $category->name }}
                                        @endif
                                        @if($category->default)
                                            <span class="tag tag-active">{{ t('radio.category.default') }}</span>
                                        @endif
                                    </span></td>
                                    <td data-label="{{ t('radio.category.count') }}"><span class="cell"><a href="{{ url($library, ['category' => $category->id]) }}">{{ $category->count }}</a></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        @if($writes)
            <form method="post" action="{{ url($path) }}" class="panel narrow">
                {{ csrf() }}
                <h2>{{ t('radio.category.new') }}</h2>
                @include('form', ['form' => $form])
                <button class="btn btn-main">{{ t('radio.category.create') }}</button>
            </form>
        @else
            <p class="note">{{ icon('info') }}<span>{{ t('radio.library.read_only') }}</span></p>
        @endif
    @endif
@endsection
