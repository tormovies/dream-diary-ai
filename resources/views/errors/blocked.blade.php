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
        </p>
        <p class="blocked-p">
            Если вам нужны данные с этого сайта для своего проекта, исследования или идеи —
            просто напишите владельцу на
            <a href="mailto:admin@free-games.ru" class="blocked-link">admin@free-games.ru</a>:
            я открыт к диалогу и готов помочь с любыми вопросами, договориться о доступе к данным
            или обсудить сотрудничество.
        </p>
        <p class="blocked-muted">
            Считаете блокировку ошибочной — тоже пишите, разберёмся.
        </p>
        <div>
            <a href="{{ route('home') }}" class="blocked-btn">На главную</a>
            <a href="mailto:admin@free-games.ru" class="blocked-btn blocked-btn-secondary">Написать владельцу</a>
        </div>
    </div>
@endsection
