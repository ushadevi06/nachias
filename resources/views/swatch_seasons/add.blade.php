@extends('layouts.common')
@section('title', ($swatchSeason ? 'Edit Swatch Season' : 'Add Swatch Season') . ' - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="col-lg-12">
                @include('flash_messages')
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="card-header-box">
                        <h4>{{ $swatchSeason ? 'Edit' : 'Add' }} Swatch Season</h4>
                    </div>
                    <form action="{{ url('swatch_seasons/add' . ($swatchSeason ? '/' . $swatchSeason->id : '')) }}" method="POST" class="common-form" autocomplete="off">
                        @csrf
                        <div class="row g-4 justify-content-center">
                            <div class="col-md-6 col-xl-12">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control text-uppercase @error('season_code') is-invalid @enderror" id="season_code" placeholder="e.g. B10, C20" name="season_code" value="{{ old('season_code', $swatchSeason->season_code ?? '') }}" required>
                                    <label for="season_code">Season Code <span class="text-danger">*</span></label>
                                </div>
                                @error('season_code')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-12">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" placeholder="e.g. Delivery before Feb 10" name="name" value="{{ old('name', $swatchSeason->name ?? '') }}">
                                    <label for="name">Description / Name</label>
                                </div>
                                @error('name')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-12">
                                <div class="form-floating form-floating-outline">
                                    <select name="status" id="status" class="select2 form-select @error('status') is-invalid @enderror" data-placeholder="Select Status" required>
                                        <option value="">Select Status</option>
                                        <option value="Active" {{ old('status', $swatchSeason->status ?? 'Active') == 'Active' ? 'selected' : '' }}>Active</option>
                                        <option value="Inactive" {{ old('status', $swatchSeason->status ?? '') == 'Inactive' ? 'selected' : '' }}>Inactive</option>
                                    </select>
                                    <label for="status">Status <span class="text-danger">*</span></label>
                                </div>
                                @error('status')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-lg-12 text-end">
                                <button type="submit" class="btn btn-primary">Submit</button>
                                <a href="{{ url('swatch_seasons') }}" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
