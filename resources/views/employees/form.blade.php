@extends('layouts.app')

@section('title')
    {{ $employee->exists ? 'Edit ' . $employee->name : 'New employee' }}
@endsection

@section('css')
    @include('employees.partials.styles')
    <style>
        .hr-form .form-label { font-weight:600; font-size:.86rem; color:#334155; }
        .hr-form .form-control, .hr-form .form-select { border-radius:10px; min-height:42px; }
        .hr-form .input-group-text { border-radius:10px 0 0 10px; }
        .hr-form .input-group .form-control { border-radius:0 10px 10px 0; }
        .hr-form .form-text { font-size:.78rem; }
        .hr-form-actions { display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap; }
        .hr-form-actions .btn { min-width:130px; border-radius:10px; }
        @media (max-width: 575px) { .hr-form-actions .btn { flex:1 1 auto; } }
    </style>
@endsection

@section('content')
@php $old = function ($k, $default = null) use ($employee) { return old($k, $default ?? $employee->{$k}); }; @endphp
<div class="container-fluid py-4 db-page" style="max-width:980px">
    <div class="db-head">
        <div>
            <h1><i class="fas {{ $employee->exists ? 'fa-user-edit' : 'fa-user-plus' }}"></i> {{ $employee->exists ? 'Edit employee' : 'New employee' }}</h1>
            <p>{{ $employee->exists ? $employee->name : 'Their monthly salary is used when you make the salary sheet.' }}</p>
        </div>
        <div class="db-head-actions">
            <a href="{{ $employee->exists ? route('employees.show', $employee) : route('employees.index') }}" class="db-hbtn"><i class="fas fa-arrow-left"></i> Back</a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger rounded-3">
            <strong>Please fix:</strong>
            <ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $employee->exists ? route('employees.update', $employee) : route('employees.store') }}" class="hr-form" novalidate>
        @csrf
        @if($employee->exists) @method('PUT') @endif

        <div class="hr-card">
            <h2><i class="fas fa-user"></i> Basic info</h2>
            <div class="row g-3">
                @if($technicians->isNotEmpty() || $employee->technician_id)
                    <div class="col-12">
                        <label class="form-label" for="technician_id">Link to technician <span class="text-muted fw-normal">(optional)</span></label>
                        <select id="technician_id" name="technician_id" class="form-select">
                            <option value="">Not a technician</option>
                            @if($employee->technician_id && !$technicians->contains('id', $employee->technician_id) && $employee->technician)
                                <option value="{{ $employee->technician_id }}" selected>{{ $employee->technician->name }} · {{ $employee->technician->phone }}</option>
                            @endif
                            @foreach($technicians as $t)
                                <option value="{{ $t->id }}" data-name="{{ $t->name }}" data-phone="{{ $t->phone }}"
                                    {{ (string) $old('technician_id') === (string) $t->id ? 'selected' : '' }}>{{ $t->name }} · {{ $t->phone }}{{ $t->status !== 'active' ? ' (inactive)' : '' }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Pick one to fill name &amp; phone from the Technicians list. Tickets stay with the technician.</div>
                    </div>
                @endif
                <div class="col-md-6">
                    <label class="form-label" for="name">Full name <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ $old('name') }}" required maxlength="120" autocomplete="off">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ $old('phone') }}" maxlength="30" inputmode="tel" placeholder="01XXXXXXXXX">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="designation">Designation / role <span class="text-danger">*</span></label>
                    <input type="text" id="designation" name="designation" list="hr-designations" class="form-control @error('designation') is-invalid @enderror"
                           value="{{ $old('designation') }}" required maxlength="80" placeholder="e.g. Technician, Bill Collector" autocomplete="off">
                    <datalist id="hr-designations">@foreach($designations as $d)<option value="{{ $d }}">@endforeach</datalist>
                    @error('designation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="join_date">Join date</label>
                    <input type="date" id="join_date" name="join_date" class="form-control @error('join_date') is-invalid @enderror"
                           value="{{ old('join_date', optional($employee->join_date)->format('Y-m-d')) }}">
                    <div class="form-text">Salary sheets start from the month they join.</div>
                    @error('join_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="nid">NID</label>
                    <input type="text" id="nid" name="nid" class="form-control @error('nid') is-invalid @enderror" value="{{ $old('nid') }}" maxlength="30" inputmode="numeric">
                    @error('nid')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="address">Address</label>
                    <input type="text" id="address" name="address" class="form-control @error('address') is-invalid @enderror" value="{{ $old('address') }}" maxlength="1000">
                    @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="hr-card">
            <h2><i class="fas fa-wallet"></i> Salary &amp; payment</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="monthly_salary">Monthly salary <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text">৳</span>
                        <input type="number" id="monthly_salary" name="monthly_salary" class="form-control @error('monthly_salary') is-invalid @enderror"
                               value="{{ old('monthly_salary', $employee->monthly_salary !== null ? (float) $employee->monthly_salary : '') }}" min="0" step="0.01" required inputmode="decimal">
                        @error('monthly_salary')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if($employee->exists)<div class="form-text">Changes new salary sheets only; months already made keep their amount.</div>@endif
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="payment_method">Usually paid by <span class="text-danger">*</span></label>
                    <select id="payment_method" name="payment_method" class="form-select @error('payment_method') is-invalid @enderror">
                        @foreach($methods as $k => $l)
                            <option value="{{ $k }}" {{ $old('payment_method') === $k ? 'selected' : '' }}>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="payment_account">Account / number</label>
                    <input type="text" id="payment_account" name="payment_account" class="form-control @error('payment_account') is-invalid @enderror"
                           value="{{ $old('payment_account') }}" maxlength="120" placeholder="bKash/Nagad no. or bank a/c">
                    @error('payment_account')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="hr-card">
            <h2><i class="fas fa-toggle-on"></i> Status &amp; notes</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="active" {{ $old('status') === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $old('status') === 'inactive' ? 'selected' : '' }}>Inactive (left)</option>
                    </select>
                </div>
                <div class="col-md-4" id="hr-left-wrap">
                    <label class="form-label" for="left_at">Left on</label>
                    <input type="date" id="left_at" name="left_at" class="form-control" value="{{ old('left_at', optional($employee->left_at)->format('Y-m-d')) }}">
                </div>
                <div class="col-12">
                    <label class="form-label" for="notes">Notes</label>
                    <textarea id="notes" name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror" maxlength="2000">{{ $old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="hr-form-actions">
            <a href="{{ $employee->exists ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-light border">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ $employee->exists ? 'Save changes' : 'Add employee' }}</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
    @include('employees.partials.scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var status = document.getElementById('status'), wrap = document.getElementById('hr-left-wrap');
        var sync = function () { wrap.classList.toggle('d-none', status.value !== 'inactive'); };
        status.addEventListener('change', sync); sync();

        var tech = document.getElementById('technician_id');
        if (tech) {
            tech.addEventListener('change', function () {
                var o = tech.options[tech.selectedIndex];
                if (!o || !o.dataset.name) { return; }
                var name = document.getElementById('name'), phone = document.getElementById('phone'), des = document.getElementById('designation');
                if (!name.value) { name.value = o.dataset.name; }
                if (!phone.value) { phone.value = o.dataset.phone || ''; }
                if (!des.value) { des.value = 'Technician'; }
            });
        }
    });
    </script>
@endsection
