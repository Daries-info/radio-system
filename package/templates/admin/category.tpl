@extends('admin/layout')
@section('title', $category->name)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($list) }}">{{ icon('arrow-left', 16) }}{{ t('radio.categories') }}</a>
            <h1>{{ $category->name }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
    <form method="post" action="{{ url($path) }}" class="panel narrow">
        {{ csrf() }}
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('save') }}</button>
    </form>
    @if($category->default)
        <p class="note">{{ icon('info') }}<span>{{ t('radio.category.default_help') }}</span></p>
    @else
        <section class="panel narrow danger-zone">
            <h2>{{ t('radio.category.delete') }}</h2>
            <p class="muted">{{ t('radio.category.delete_help') }}</p>
            @if($warning !== '')
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $warning }}</span></p>
            @endif
            <form method="post" action="{{ url(sprintf('%s/delete', $path)) }}" data-confirm="{{ trim(sprintf('%s %s', t('radio.category.delete_confirm', ['name' => $category->name]), $warning)) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('radio.category.delete') }}</button>
            </form>
        </section>
    @endif
@endsection
