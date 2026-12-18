@extends('emails.layout')

@section('title', 'Your claim has been registered')
@section('preheader', 'We have registered your claim and will keep you informed.')
@section('heading', 'Your claim has been registered')

@section('content')
    <p style="margin:0 0 14px 0;">Hi {{ $firstName }},</p>

    <p style="margin:0 0 18px 0;">We have registered your claim. Our team will contact you with the next steps.</p>

    @include('emails.partials.detail', ['label' => 'Reference', 'value' => $reference])
    @include('emails.partials.detail', ['label' => 'Property', 'value' => $propertyAddress])
    @include('emails.partials.detail', ['label' => 'Damage', 'value' => $damageType])

    @if ($hasDocument)
        <p style="margin:18px 0 0 0;font-size:14px;line-height:1.65;">Your claim document is attached.</p>
    @endif
@endsection
