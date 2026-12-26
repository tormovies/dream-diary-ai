@extends('layouts.bare')

@section('title', 'Доступ ограничен (403)')

@section('content')
    <div class="blocked-card">
        <div class="blocked-icon">✋</div>
        <h1 class="blocked-h1">Доступ с вашего адреса ограничен</h1>
        <p class="blocked-p">
            Мы зафиксировали автоматические запросы с вашего IP-адреса, которые создают избыточную
            нагрузку на сервис и мешают другим посетителям.
        </p>
        <p class="blocked-p">
            Настоятельно просим прекратить автоматический сбор данных с этого сайта.
            Если вы считаете блокировку ошибочной — напишите нам на
            <a href="mailto:admin@free-games.ru" class="blocked-link">admin@free-games.ru</a>, и мы разберёмся.
        </p>
        <div>
            <a href="{{ route('home') }}" class="blocked-btn">На главную</a>
            <a href="mailto:admin@free-games.ru" class="blocked-btn blocked-btn-secondary">Написать нам</a>
        </div>
    </div>
@endsection
