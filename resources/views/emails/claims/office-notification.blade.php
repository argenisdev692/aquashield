@extends('emails.layout')

@section('title', 'New claim')
@section('preheader', 'A new claim has been registered.')
@section('heading', 'New claim registered')

@section('content')
    @include('emails.partials.detail', ['label' => 'Reference', 'value' => $reference])
    @include('emails.partials.detail', ['label' => 'Customer', 'value' => $claimant ?: 'Not provided'])
    @include('emails.partials.detail', ['label' => 'Property', 'value' => $propertyAddress])
    @include('emails.partials.detail', ['label' => 'Damage', 'value' => $damageType])
    @include('emails.partials.detail', ['label' => 'Referred by', 'value' => $referrer])

    @include('emails.partials.button', ['url' => $url, 'label' => 'Open the claim'])
@endsection
