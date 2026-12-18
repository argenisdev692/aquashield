@extends('emails.layout')

@section('title', 'A claim has been assigned to you')
@section('preheader', 'You are the public adjuster of a claim.')
@section('heading', 'A claim has been assigned to you')

@section('content')
    <p style="margin:0 0 14px 0;">Hi {{ $adjusterFirstName }},</p>

    <p style="margin:0 0 18px 0;">You are now the public adjuster of this claim.</p>

    @include('emails.partials.detail', ['label' => 'Reference', 'value' => $reference])
    @include('emails.partials.detail', ['label' => 'Customer', 'value' => $claimant ?: 'Not provided'])
    @include('emails.partials.detail', ['label' => 'Property', 'value' => $propertyAddress])
    @include('emails.partials.detail', ['label' => 'Damage', 'value' => $damageType])
    @include('emails.partials.detail', ['label' => 'Date of loss', 'value' => $dateOfLoss ?: 'Not provided'])
    @include('emails.partials.detail', ['label' => 'Insurer', 'value' => $insuranceCompany ?: 'Not provided'])
    @include('emails.partials.detail', ['label' => 'Policy', 'value' => $policyNumber])
    @include('emails.partials.detail', ['label' => 'Claim number', 'value' => $claimNumber ?: 'Not provided'])

    <p style="margin:18px 0 0 0;font-size:14px;line-height:1.65;">
        {{ $hasDocument ? 'The claim document is attached.' : 'There is no document attached. The office will send it separately.' }}
    </p>
@endsection
