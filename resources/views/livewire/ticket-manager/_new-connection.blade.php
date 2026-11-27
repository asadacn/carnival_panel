{{-- New connection: the client is created as "Pending" with this ticket. The customer ID can be
     left empty and added later, when the ISP sends it (on the ticket or the client profile). --}}
<div class="tk-nc">
    <div class="tk-nc-note">
        <i class="fas fa-info-circle me-1"></i>
        A new client is saved as <b>Pending</b>. Leave the customer ID empty if the ISP has not given it yet; add it on this ticket later.
        The client becomes <b>Active</b> when it has the ID and this ticket is closed.
    </div>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <label class="form-label" for="ncName">গ্রাহকের নাম (Name) <span class="text-danger">*</span></label>
            <input id="ncName" type="text" class="form-control rounded-pill" wire:model.defer="nc_name" maxlength="255" autocomplete="off">
            @error('nc_name') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-3">
            <label class="form-label" for="ncContact">মোবাইল (Phone) <span class="text-danger">*</span></label>
            <input id="ncContact" type="tel" class="form-control rounded-pill" wire:model.defer="nc_contact" maxlength="15" placeholder="017XXXXXXXX" inputmode="tel">
            @error('nc_contact') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-3">
            <label class="form-label" for="ncContact2">Second phone</label>
            <input id="ncContact2" type="tel" class="form-control rounded-pill" wire:model.defer="nc_contact2" maxlength="15" inputmode="tel">
            @error('nc_contact2') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-12">
            <label class="form-label" for="ncAddress">ঠিকানা (Address) <span class="text-danger">*</span></label>
            <input id="ncAddress" type="text" class="form-control rounded-pill" wire:model.defer="nc_address" maxlength="500" placeholder="House, road, area, landmark">
            @error('nc_address') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-4">
            <label class="form-label" for="ncIsp">ISP</label>
            <select id="ncIsp" class="form-select rounded-pill" wire:model="nc_isp">
                @foreach($ncIsps as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('nc_isp') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-4">
            <label class="form-label" for="ncPackage">Package</label>
            <select id="ncPackage" class="form-select rounded-pill" wire:model.defer="nc_package">
                <option value="">-- choose later --</option>
                @foreach($ncPackages as $pkg)
                    <option value="{{ $pkg->title }}">{{ $pkg->title }} — ৳{{ number_format($pkg->price) }}</option>
                @endforeach
            </select>
            @error('nc_package') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-4">
            <label class="form-label" for="ncUsername">Customer ID <span class="tk-muted fw-normal">(if the ISP already gave it)</span></label>
            <input id="ncUsername" type="text" class="form-control rounded-pill" wire:model.defer="nc_username" maxlength="255" placeholder="Leave empty = pending" autocomplete="off">
            @error('nc_username') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>
