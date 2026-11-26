@extends('layouts.app')
@section('title')
    @lang('crud.add_new') @lang('models/clients.singular')
@endsection
@section('css')
    @include('clients.partials.form_styles')
@endsection
@section('content')
    <section class="section">
        <x-cv-hero title="Add a client" bn="নতুন ক্লায়েন্ট" icon="fa-user-plus"
                   subtitle="Contact, connection, equipment and billing in one form.">
            <a href="{{ route('clients.index') }}" class="cv-hbtn"><i class="fas fa-arrow-left"></i> All clients</a>
        </x-cv-hero>
        <div class="content">
            @include('stisla-templates::common.errors')
            <div class="section-body cv-form">
                <div class="card">
                    <div class="card-body">
                        {!! Form::open(['route' => 'clients.store']) !!}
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
