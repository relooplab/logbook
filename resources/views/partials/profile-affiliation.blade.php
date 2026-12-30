@php
    $affUser = $affUser ?? ($user ?? null);
@endphp
@if ($affUser)
    @php
        $univ = $affUser->primaryUniversity();
        $pivot = $univ?->pivot;
        $faculty = $pivot?->faculty_id ? \App\Models\Faculty::find($pivot->faculty_id) : null;
        $department = $pivot?->department_id ? \App\Models\Department::find($pivot->department_id) : null;
        $prodi = $pivot?->study_program_id ? \App\Models\StudyProgram::find($pivot->study_program_id) : null;
        $hasAff = ($affUser->isDosen() && $affUser->nidn) || ($affUser->isMahasiswa() && $affUser->nim) || $univ;
    @endphp
    @if ($hasAff)
        <div class="mt-6 pt-4 border-t border-border">
            <h3 class="text-sm font-semibold mb-3">Afiliasi</h3>
            <div class="grid sm:grid-cols-2 gap-2 text-sm text-text-secondary">
                @if ($affUser->isDosen() && $affUser->nidn)
                    <div class="flex items-center gap-2"><x-icon name="id-card" class="icon-sm text-accent-blue" /> <span>NIDN: <span class="text-text-primary font-medium">{{ $affUser->nidn }}</span></span></div>
                @endif
                @if ($affUser->isMahasiswa() && $affUser->nim)
                    <div class="flex items-center gap-2"><x-icon name="ticket" class="icon-sm text-accent-purple" /> <span>NIM: <span class="text-text-primary font-medium">{{ $affUser->nim }}</span></span></div>
                @endif
                @if ($univ)
                    <div class="flex items-center gap-2"><x-icon name="landmark" class="icon-sm text-accent-teal" /> <span>{{ $univ->name }}</span></div>
                @endif
                @if ($faculty)
                    <div class="flex items-center gap-2"><x-icon name="building-2" class="icon-sm text-accent-teal" /> <span>{{ $faculty->name }}</span></div>
                @endif
                @if ($department)
                    <div class="flex items-center gap-2"><x-icon name="building" class="icon-sm text-accent-purple" /> <span>{{ $department->name }}</span></div>
                @endif
                @if ($prodi)
                    <div class="flex items-center gap-2"><x-icon name="graduation-cap" class="icon-sm text-accent-purple" /> <span>{{ $prodi->name }}</span></div>
                @endif
            </div>
        </div>
    @endif
@endif
