@extends('pdf.layout', ['subtitle' => ($test->subject?->name ?? '').' · '.$test->duration_minutes.' daqiqa · o‘tish bali '.$test->pass_percentage.'%'])

@section('content')
    @include('pdf.partials.stats')

    <h2>Savollar tahlili</h2>
    @if ($analytics->isEmpty())
        <div class="empty">Hali yakunlangan urinishlar yo‘q.</div>
    @else
        <table class="data">
            <thead><tr><th>#</th><th>Savol</th><th class="num">Ko‘rgan</th><th class="num">Javob bergan</th><th class="num">To‘g‘ri</th><th class="num">To‘g‘ri %</th></tr></thead>
            <tbody>
            @foreach ($analytics as $index => $row)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($row['prompt'], 110) }}</td>
                    <td class="num">{{ $row['seen'] }}</td>
                    <td class="num">{{ $row['answered'] }}</td>
                    <td class="num">{{ $row['correct'] }}</td>
                    <td class="num">{{ number_format($row['correct_rate'], 1) }}%</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Natijalar</h2>
    @if ($results->isEmpty())
        <div class="empty">Natijalar yo‘q.</div>
    @else
        <table class="data">
            <thead><tr><th>Talaba</th><th>Raqam</th><th class="num">Natija</th><th class="num">To‘g‘ri</th><th class="num">Vaqt</th><th>Holat</th></tr></thead>
            <tbody>
            @foreach ($results as $result)
                <tr>
                    <td>{{ $result->student?->name }}</td>
                    <td>{{ $result->student?->student_number }}</td>
                    <td class="num">{{ number_format($result->percentage, 1) }}%</td>
                    <td class="num">{{ $result->correct_answers }}</td>
                    <td class="num">{{ gmdate('H:i:s', $result->elapsed_seconds) }}</td>
                    <td><span class="{{ $result->percentage >= $test->pass_percentage ? 'pass' : 'fail' }}">{{ $result->percentage >= $test->pass_percentage ? 'O‘tdi' : 'O‘tmadi' }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
