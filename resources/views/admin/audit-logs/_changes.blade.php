@php
    $fields = $log->changedFields();
@endphp

@if (! empty($fields))
    <details class="mt-2">
        <summary class="cursor-pointer text-[11px] font-semibold text-[#254EDB] underline decoration-[#254EDB]/30 underline-offset-4 hover:decoration-[#254EDB]">
            Lihat perubahan
        </summary>
        <dl class="mt-2 space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-[11px]">
            @foreach ($fields as $field)
                <div class="grid grid-cols-[110px_minmax(0,1fr)] gap-2">
                    <dt class="text-slate-500">{{ $field['label'] }}</dt>
                    <dd class="break-words text-slate-700">
                        <span class="text-slate-400">{{ \App\Models\AuditLog::formatValue($field['old']) }}</span>
                        <span class="mx-1 text-slate-400">&rarr;</span>
                        <span class="font-medium">{{ \App\Models\AuditLog::formatValue($field['new']) }}</span>
                    </dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
