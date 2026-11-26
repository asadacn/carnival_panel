@extends('layouts.app')
@section('title')
    @lang('crud.edit') @lang('models/clients.singular')
@endsection
@section('css')
    @include('clients.partials.form_styles')
@endsection
@section('content')
    <section class="section">
        <x-cv-hero :title="'Edit ' . $client->name" bn="ক্লায়েন্ট সম্পাদনা" icon="fa-user-edit"
                   :subtitle="$client->username ? 'Client ID ' . $client->username : 'Change contact, connection, equipment or billing.'">
            <a href="{{ route('clients.show', $client->id) }}" class="cv-hbtn"><i class="fas fa-arrow-left"></i> Back to profile</a>
        </x-cv-hero>
        <div class="content">
            @include('stisla-templates::common.errors')
            <div class="section-body cv-form">
                <div class="card">
                    <div class="card-body">
                        {!! Form::model($client, ['route' => ['clients.update', $client->id], 'method' => 'patch']) !!}
                            <div class="row">
                                @include('clients.fields')
                            </div>
                        {!! Form::close() !!}
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
