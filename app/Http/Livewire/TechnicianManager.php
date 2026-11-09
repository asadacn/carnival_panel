<?php

namespace App\Http\Livewire;

use Livewire\Component;
use App\Models\Technician;

class TechnicianManager extends Component
{
    public $technicians, $name, $phone, $telegram_id, $whatsapp_number, $status = 'active', $technician_id;
    public $isEdit = false;

    protected $rules = [
        'name' => 'required|string|max:100',
        'phone' => 'required|unique:technicians,phone',
        'telegram_id' => 'nullable|string|max:100',
        'whatsapp_number' => 'nullable|string|max:100',
        'status' => 'required|in:active,inactive'
    ];

    public function render()
    {
        // open / total tickets per technician, so the list shows who is busy
        $this->technicians = Technician::withCount([
            'tickets as open_tickets' => function ($q) {
                $q->active();
            },
            'tickets as total_tickets',
        ])->orderBy('id', 'desc')->get();

        return view('livewire.technician-manager');
    }

    public function resetForm()
    {
        $this->reset(['name', 'phone', 'telegram_id', 'whatsapp_number', 'status', 'isEdit', 'technician_id']);
        $this->status = 'active';
    }

    public function store()
    {
        $this->validate();
        Technician::create([
            'name' => $this->name,
            'phone' => $this->phone,
            'telegram_id' => $this->telegram_id,
            'whatsapp_number' => $this->whatsapp_number,
            'status' => $this->status,
        ]);

        session()->flash('success', 'Technician added successfully!');
        $this->resetForm();
    }

    public function edit($id)
    {
        $tech = Technician::findOrFail($id);
        $this->technician_id = $tech->id;
        $this->name = $tech->name;
        $this->phone = $tech->phone;
        $this->telegram_id = $tech->telegram_id;
        $this->whatsapp_number = $tech->whatsapp_number;
        $this->status = $tech->status;
        $this->isEdit = true;
    }

    public function update()
    {
        $this->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|unique:technicians,phone,' . $this->technician_id,
            'status' => 'required|in:active,inactive',
        ]);

        $tech = Technician::findOrFail($this->technician_id);
        $tech->update([
            'name' => $this->name,
            'phone' => $this->phone,
            'telegram_id' => $this->telegram_id,
            'whatsapp_number' => $this->whatsapp_number,
            'status' => $this->status,
        ]);

        session()->flash('success', 'Technician updated successfully!');
        $this->resetForm();
    }

    public function delete($id)
    {
        $tech = Technician::findOrFail($id);

        // Deleting would silently remove the technician from every old ticket (and from the analytics).
        $tickets = $tech->tickets()->count();
        if ($tickets > 0) {
            session()->flash('error', "{$tech->name} has {$tickets} ticket" . ($tickets > 1 ? 's' : '')
                . ' on record, so they cannot be deleted. Set them to Inactive instead: they will no longer appear in the assign list.');

            return;
        }

        $tech->delete();
        session()->flash('success', 'Technician deleted!');
    }
}
