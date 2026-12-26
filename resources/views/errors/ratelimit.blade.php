@extends('layouts.bare')

@section('title', 'Слишком много запросов (429)')

@section('content')
    <div class="blocked-card">
        <div class="blocked-icon">⏳</div>
        <h1 class="blocked-h1">Слишком много запросов</h1>
        <p class="blocked-p">
            С вашего адреса поступает слишком много обращений. Пожалуйста, сделайте паузу
            и попробуйте позже — обычно достаточно одной-двух минут.
        </p>
        <p class="blocked-muted">
            Если вам кажется, что это ошибка, напишите нам на
            <a href="mailto:admin@free-games.ru" class="blocked-link">admin@free-games.ru</a>.
        </p>
        <div>
            <a href="{{ route('home') }}" class="blocked-btn">На главную</a>
        </div>
    </div>
@endsection
