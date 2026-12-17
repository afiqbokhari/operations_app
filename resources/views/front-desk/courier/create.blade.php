@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">

    <div class="mb-6">
        <a href="{{ route('front-desk.courier.index') }}" class="text-blue-600 dark:text-blue-500 hover:underline">← Back to Courier Log</a>
    </div>

    <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-6">Log New Courier Item</h1>

    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-6">
        <form method="POST" action="{{ route('front-desk.courier.store') }}">
            @csrf

            <div class="grid gap-6 mb-6 md:grid-cols-2">
                {{-- Date Handed --}}
                <div>
                    <label for="date_handed" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Date Handed *</label>
                    <input type="date" name="date_handed" id="date_handed"
                        value="{{ old('date_handed', date('Y-m-d')) }}" required
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('date_handed')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Reference Number --}}
                <div>
                    <label for="reference_number" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Reference Number</label>
                    <input type="text" name="reference_number" id="reference_number" value="{{ old('reference_number') }}"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('reference_number')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Handed By --}}
                <div>
                    <label for="handed_by" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Handed By</label>
                    <select name="handed_by" id="handed_by"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""></option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" {{ old('handed_by', auth()->id()) == $user->id ? 'selected' : '' }}>
                                {{ $user->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('handed_by')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Contact Name (autofill) --}}
                <div>
                    <label for="contact_name" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Addressee / Contact</label>
                    <div x-data="{
                        open: false,
                        search: '',
                        selected: '{{ addslashes(old('contact_name', '')) }}',
                        contacts: {{ Js::from($contacts->map(fn($c) => ['name' => $c->name, 'company' => $c->company])) }},
                        filteredContacts: []
                    }" class="relative">
                        <input type="text" name="contact_name" id="contact_name" x-model="selected"
                            @input.debounce.200ms="
                                search = selected.toLowerCase();
                                if (search.length >= 2) {
                                    filteredContacts = contacts.filter(c =>
                                        c.name.toLowerCase().includes(search) ||
                                        (c.company && c.company.toLowerCase().includes(search))
                                    );
                                    open = true;
                                } else {
                                    open = false;
                                }
                            "
                            @focus="
                                if (selected.length >= 2) {
                                    filteredContacts = contacts.filter(c =>
                                        c.name.toLowerCase().includes(selected.toLowerCase()) ||
                                        (c.company && c.company.toLowerCase().includes(selected.toLowerCase()))
                                    );
                                    open = true;
                                }
                            "
                            @keydown.escape="open = false"
                            class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">

                        <div x-show="open" x-cloak @click.away="open = false"
                            class="absolute top-full left-0 mt-1 w-full bg-white dark:bg-gray-700 border dark:border-gray-600 rounded-lg shadow-lg z-50 max-h-48 overflow-y-auto">
                            <template x-for="contact in filteredContacts" :key="contact.name">
                                <div @click="selected = contact.name; open = false"
                                    class="px-4 py-2.5 text-sm text-gray-700 dark:text-gray-300 hover:bg-blue-50 dark:hover:bg-gray-600 cursor-pointer border-b dark:border-gray-600 last:border-0">
                                    <span x-text="contact.name"></span>
                                    <span x-show="contact.company" class="text-xs text-gray-400 ml-1" x-text="'(' + contact.company + ')'"></span>
                                </div>
                            </template>
                            <div x-show="filteredContacts.length === 0" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                                No contacts found matching "<span x-text="search"></span>"
                            </div>
                        </div>
                    </div>
                    @error('contact_name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Address To --}}
                <div>
                    <label for="address_to" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Address To *</label>
                    <input type="text" name="address_to" id="address_to" value="{{ old('address_to') }}" required
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('address_to')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Matter (autofill) --}}
                <div>
                    <label for="matter_name" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Matter / Case Reference</label>
                    <div x-data="{
                        open: false,
                        search: '',
                        selectedName: '{{ addslashes(old('matter_name', '')) }}',
                        matters: {{ Js::from($matters->map(fn($m) => ['id' => $m->id, 'name' => $m->name])) }},
                        filteredMatters: []
                    }" class="relative">
                        <input type="text" name="matter_name" id="matter_name" x-model="selectedName"
                            @input.debounce.200ms="
                                search = selectedName.toLowerCase();
                                if (search.length >= 2) {
                                    filteredMatters = matters.filter(m => m.name.toLowerCase().includes(search));
                                    open = true;
                                } else {
                                    open = false;
                                }
                            "
                            @focus="
                                if (selectedName.length >= 2) {
                                    filteredMatters = matters.filter(m => m.name.toLowerCase().includes(selectedName.toLowerCase()));
                                    open = true;
                                }
                            "
                            @keydown.escape="open = false"
                            class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">

                        <div x-show="open" x-cloak @click.away="open = false"
                            class="absolute top-full left-0 mt-1 w-full bg-white dark:bg-gray-700 border dark:border-gray-600 rounded-lg shadow-lg z-50 max-h-48 overflow-y-auto">
                            <template x-for="matter in filteredMatters" :key="matter.id">
                                <div @click="selectedName = matter.name; open = false"
                                    class="px-4 py-2.5 text-sm text-gray-700 dark:text-gray-300 hover:bg-blue-50 dark:hover:bg-gray-600 cursor-pointer border-b dark:border-gray-600 last:border-0"
                                    x-text="matter.name"></div>
                            </template>
                            <div x-show="filteredMatters.length === 0" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                                No matters found matching "<span x-text="search"></span>"
                            </div>
                        </div>
                    </div>
                    @error('matter_name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Case Reference --}}
                <div>
                    <label for="case_reference" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Case Reference</label>
                    <input type="text" name="case_reference" id="case_reference" value="{{ old('case_reference') }}" maxlength="20"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('case_reference')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Courier Company --}}
                <div>
                    <label for="courier_company" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Courier Company</label>
                    <input type="text" name="courier_company" id="courier_company" value="{{ old('courier_company') }}"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('courier_company')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Tracking Number --}}
                <div>
                    <label for="tracking_number" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Tracking Number</label>
                    <input type="text" name="tracking_number" id="tracking_number" value="{{ old('tracking_number') }}"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @error('tracking_number')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Document Types --}}
            <div class="mb-6" x-data="{
                types: {{ json_encode(old('doc_type', ['Letter'])) }},
                otherType: ''
            }">
                <label class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Document Type(s) *</label>

                <div class="flex flex-wrap gap-2 mb-3">
                    <template x-for="type in ['Letter', 'Cash', 'Cheque', 'Forms', 'Final Awards', 'Decisions', 'Package', 'Others']" :key="type">
                        <label :class="[
                            'flex items-center px-3 py-1.5 text-sm font-medium rounded cursor-pointer transition-all duration-200',
                            types.includes(type)
                                ? 'bg-blue-600 text-white hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600'
                                : 'bg-gray-200 text-gray-700 hover:bg-gray-300 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'
                        ]"
                            @click="if(types.includes(type)) { types = types.filter(t => t !== type); } else { types.push(type); }">
                            <span x-text="type"></span>
                        </label>
                    </template>
                </div>

                <div class="mb-3" x-show="types.includes('Others')">
                    <label for="doc-type-other-input" class="block mb-1 text-sm font-medium text-gray-900 dark:text-white">Other document type:</label>
                    <input type="text" id="doc-type-other-input" x-model="otherType"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>

                @error('doc_type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror

                <template x-for="type in types" :key="type">
                    <input type="hidden" name="doc_type[]" :value="type">
                </template>
                <template x-if="otherType && otherType.trim() !== ''">
                    <input type="hidden" name="doc_type[]" :value="otherType">
                </template>
            </div>

            {{-- Details --}}
            <div class="mb-6">
                <label for="details" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Details</label>
                <textarea name="details" id="details" rows="3"
                    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">{{ old('details') }}</textarea>
                @error('details')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            {{-- Remarks --}}
            <div class="mb-6">
                <label for="remarks" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Remarks</label>
                <textarea name="remarks" id="remarks" rows="2"
                    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">{{ old('remarks') }}</textarea>
                @error('remarks')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="flex justify-end space-x-2">
                <a href="{{ route('front-desk.courier.index') }}"
                    class="text-gray-500 bg-white hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 rounded-lg border border-gray-200 text-sm font-medium px-5 py-2.5 hover:text-gray-900 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500 dark:hover:text-white dark:hover:bg-gray-600">
                    Cancel
                </a>
                <button type="submit"
                    class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-blue-600 dark:hover:bg-blue-700">
                    Log Item
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
