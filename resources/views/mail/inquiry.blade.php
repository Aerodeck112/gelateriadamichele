Cerere nouă pe site: {{ $inquiry->reference }}
Tip: {{ $inquiry->type }}
Primită: {{ $inquiry->created_at->format('d.m.Y H:i') }}

Detaliile se văd doar în panou (acest e-mail nu conține date personale):
{{ url('/admin/cereri/'.$inquiry->id) }}
