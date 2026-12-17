@props(['label'])

<span @class([
    'inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold',
    'bg-slate-100 text-slate-700' => $label->color === 'slate',
    'bg-blue-50 text-blue-700' => $label->color === 'blue',
    'bg-emerald-50 text-emerald-700' => $label->color === 'emerald',
    'bg-amber-50 text-amber-700' => $label->color === 'amber',
    'bg-red-50 text-red-700' => $label->color === 'red',
    'bg-violet-50 text-violet-700' => $label->color === 'violet',
    'bg-rose-50 text-rose-700' => $label->color === 'rose',
])>{{ $label->name }}</span>
