@extends('emails.layout')

@section('title', 'New contact message')
@section('preheader', 'A visitor sent a message through the website form.')
@section('heading', 'New contact message')

@section('content')
    <p style="margin:0 0 14px 0;">
        A visitor sent a message through the website contact form. Sign in to read it in the contact inbox.
    </p>

    @include('emails.partials.button', [
        'url' => rtrim(config('app.url'), '/').'/contact-supports/'.$uuid,
        'label' => 'Open the message',
    ])
@endsection
