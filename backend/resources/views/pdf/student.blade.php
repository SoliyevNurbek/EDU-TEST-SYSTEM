@extends('pdf.layout', ['subtitle' => $student->name.($student->student_number ? ' · '.$student->student_number : '')])

@section('content')
    @include('pdf.partials.stats')
    <h2>Talaba</h2>
    <table class="data">
        <tr><th>F.I.Sh.</th><td>{{ $student->name }}</td><th>Guruh</th><td>{{ $student->enrollments->map(fn ($e) => $e->group?->name)->filter()->join(', ') ?: '—' }}</td></tr>
        <tr><th>Email</th><td>{{ $student->email }}</td><th>Student raqami</th><td>{{ $student->student_number ?? '—' }}</td></tr>
    </table>

    <h2>Test natijalari</h2>
    @if ($results->isEmpty())
        <div class="empty">Hali test topshirilmagan.</div>
    @else
        <table class="data">
            <thead><tr><th>Test</th><th>Fan</th><th class="num">Natija</th><th class="num">To‘g‘ri / Xato / Bo‘sh</th><th>Holat</th><th>Sana</th></tr></thead>
            <tbody>
            @foreach ($results as $result)
                <tr>
                    <td>{{ $result->test?->title }}</td>
                    <td>{{ $result->test?->subject?->name }}</td>
                    <td class="num">{{ number_format($result->percentage, 1) }}%</td>
                    <td class="num">{{ $result->correct_answers }} / {{ $result->incorrect_answers }} / {{ $result->unanswered_answers }}</td>
                    <td>@if ($result->test)<span class="{{ $result->percentage >= $result->test->pass_percentage ? 'pass' : 'fail' }}">{{ $result->percentage >= $result->test->pass_percentage ? 'O‘tdi' : 'O‘tmadi' }}</span>@endif</td>
                    <td>{{ $result->created_at?->format('d.m.Y H:i') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
