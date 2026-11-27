<?php

namespace App\Http\Livewire;

use Livewire\Component;
use App\Models\Technician;

class TechnicianManager extends Component
{
    public $technicians, $name, $phone, $telegram_id, $whatsapp_number, $status = 'active', $technician_id;
    public $isEdit = false;
    public $showForm = false;      // the add / edit panel is open
    public $search = '';
    public $statusFilter = '';     // '' = everyone, 'active', 'inactive'

    protected $rules = [
        'name' => 'required|string|max:100',
        'phone' => 'required|unique:technicians,phone',
        'telegram_id' => 'nullable|string|max:100',
        'whatsapp_number' => 'nullable|string|max:100',
        'status' => 'required|in:active,inactive'
    ];

    public function render()
    {
        // open / overdue / closed-this-month / total tickets per technician, so the list shows who is busy
        $all = Technician::withCount([
            'tickets as open_tickets' => function ($q) {
                $q->active();
            },
            'tickets as overdue_tickets' => function ($q) {
                $q->overdue();
            },
            'tickets as closed_this_month' => function ($q) {
                $q->inGroup('closed')->where('closed_at', '>=', now()->startOfMonth());
            },
            'tickets as total_tickets',
        ])->orderByRaw("status = 'active' desc")->orderBy('name')->get();

        $stats = [
            'all'      => $all->count(),
            'active'   => $all->where('status', 'active')->count(),
            'inactive' => $all->where('status', '!=', 'active')->count(),
            'open'     => (int) $all->sum('open_tickets'),
            'overdue'  => (int) $all->sum('overdue_tickets'),
            'closed'   => (int) $all->sum('closed_this_month'),
        ];

        $term = mb_strtolower(trim((string) $this->search));
        $this->technicians = $all->filter(function ($t) use ($term) {
            if ($this->statusFilter !== '' && $t->status !== $this->statusFilter) {
                return false;
            }
            $hay = mb_strtolower($t->name . ' ' . $t->phone . ' ' . $t->whatsapp_number . ' ' . $t->telegram_id);

            return $term === '' || mb_strpos($hay, $term) !== false;
        })->values();

        return view('livewire.technician-manager', [
            'stats'   => $stats,
            'maxOpen' => max(1, (int) $all->max('open_tickets')),
        ]);
    }

    public function setStatusFilter($value)
    {
        $this->statusFilter = in_array($value, ['active', 'inactive'], true) ? $value : '';
    }

    public function clearFilters()
    {
        $this->search = '';
        $this->statusFilter = '';
    }

    public function resetForm()
    {
        $this->reset(['name', 'phone', 'telegram_id', 'whatsapp_number', 'status', 'isEdit', 'technician_id', 'showForm']);
        $this->status = 'active';
        $this->resetValidation();
    }

    public function create()
    {
        $this->resetForm();
        $this->showForm = true;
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
        $this->resetValidation();
        $this->technician_id = $tech->id;
        $this->name = $tech->name;
        $this->phone = $tech->phone;
        $this->telegram_id = $tech->telegram_id;
        $this->whatsapp_number = $tech->whatsapp_number;
        $this->status = $tech->status;
        $this->isEdit = true;
        $this->showForm = true;
    }

    public function update()
    {
        $this->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|unique:technicians,phone,' . $this->technician_id,
            'telegram_id' => 'nullable|string|max:100',
            'whatsapp_number' => 'nullable|string|max:100',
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

    /** Quick Active <-> Inactive from the card (inactive technicians leave the assign list). */
    public function toggleStatus($id)
    {
        $tech = Technician::findOrFail($id);
        $tech->update(['status' => $tech->status === 'active' ? 'inactive' : 'active']);
        session()->flash('success', $tech->name . ' is now ' . $tech->status . '.');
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
        if ((int) $this->technician_id === (int) $id) {
            $this->resetForm();
        }
        session()->flash('success', 'Technician deleted!');
    }
}
