{{-- A plain-text email: nothing is HTML-escaped. --}}
Hello,

Please review the attached contract before it is signed: {!! rtrim($title, '.') !!}.
It was made from the template "{!! $templateName !!}". Outside this job's values, its text is word for word the approved text of that template, and it passed all seven ready-to-send checks.

@if ($clauses === [])
No clause was flagged: please review the contract as a whole.
@else
{!! count($clauses) === 1 ? 'One clause was' : count($clauses).' clauses were' !!} flagged for your attention. Your earlier contracts word {!! count($clauses) === 1 ? 'it' : 'them' !!} differently:
@foreach ($clauses as $clause)

{!! $loop->iteration !!}. {!! $clause['title'] !!}
   Used in this contract:
   {!! $clause['chosen'] === null ? '(left out of this contract)' : '"'.$clause['chosen'].'"' !!}
@foreach ($clause['others'] as $other)
   Other version ({!! implode(', ', $other['documents']) !!}):
   {!! $other['text'] === null ? '(not in these contracts)' : '"'.$other['text'].'"' !!}
@endforeach
@endforeach
@endif

Thank you.
