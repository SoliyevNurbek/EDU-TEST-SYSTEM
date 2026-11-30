@extends('pdf.layout', ['subtitle' => $teacher->name])

@section('content')
    @include('pdf.partials.stats')
    <h2>Testlar ({{ $tests->count() }})</h2>
    @if ($tests->isEmpty())
        <div class="empty">Testlar yo‘q.</div>
    @else
        <table class="data">
            <thead><tr><th>Test</th><th>Fan</th><th>Holat</th><th class="num">Natijalar</th><th class="num">O‘rtacha</th><th>Yaratilgan</th></tr></thead>
            <tbody>
            @foreach ($tests as $test)
                <tr>
                    <td>{{ $test->title }}</td>
                    <td>{{ $test->subject?->name }}</td>
                    <td>{{ $test->status->value }}</td>
                    <td class="num">{{ $test->results_count }}</td>
                    <td class="num">{{ $test->results_count ? number_format((float) $test->average_percentage, 1).'%' : '—' }}</td>
                    <td>{{ $test->created_at?->format('d.m.Y') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
