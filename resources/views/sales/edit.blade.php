@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex items-center gap-3">
        <a href="{{ route('database') }}" class="flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-600 hover:bg-slate-200">
            @include('partials.icon', ['name' => 'chevron-left', 'class' => 'h-4 w-4'])
            Kembali
        </a>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-800">Update Data</h1>
    </div>

    <div x-data="{
            draft: null,
            storageKey: 'autosave:edit-data-{{ $data->id }}:{{ auth()->id() }}',
            init() {
                const saved = localStorage.getItem(this.storageKey);
                if (saved) {
                    try {
                        this.draft = JSON.parse(saved);
                    } catch {
                        localStorage.removeItem(this.storageKey);
                    }
                }
            },
            pulihkan() {
                const form = document.querySelector('form[data-autosave=\'edit-data-{{ $data->id }}\']');
                Object.entries(this.draft).forEach(([key, value]) => {
                    if (key === '_token' || key === '_method') return;
                    const field = form.querySelector(`[name='${CSS.escape(key)}']`);
                    if (field) {
                        field.value = value;
                        field.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
                localStorage.removeItem(this.storageKey);
                this.draft = null;
            },
            buang() {
                localStorage.removeItem(this.storageKey);
                this.draft = null;
            }
        }"
    >
        <div x-show="draft" x-cloak class="mb-4 flex items-center justify-between rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-700 ring-1 ring-amber-100">
            <span>Ada draft perubahan tersimpan dari sesi sebelumnya (kena auto-logout sebelum sempat disimpan).</span>
            <div class="flex gap-2">
                <button type="button" @click="pulihkan()" class="rounded-lg bg-amber-600 px-3 py-1 text-xs font-medium text-white hover:bg-amber-700">Pulihkan</button>
                <button type="button" @click="buang()" class="rounded-lg px-3 py-1 text-xs text-amber-700 hover:bg-amber-100">Buang</button>
            </div>
        </div>

        <form action="{{ route('updatedata', $data->id) }}" method="POST" data-autosave="edit-data-{{ $data->id }}" class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-100">
            @csrf
            @include('partials.sales-form-fields', ['dropdownData' => $dropdownData, 'data' => $data, 'lockedOrgCode' => $lockedOrgCode])
            <div class="flex justify-end border-t border-slate-100 pt-4">
                <button type="submit" class="flex items-center gap-2 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
                    @include('partials.icon', ['name' => 'pencil', 'class' => 'h-4 w-4'])
                    Update
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
