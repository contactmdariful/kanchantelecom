@php
    $steps = ['received' => 'জমা নেওয়া হয়েছে', 'checking' => 'পরীক্ষা করা হচ্ছে', 'repairing' => 'মেরামত চলছে', 'ready' => 'ঠিক হয়েছে, নিয়ে যান', 'delivered' => 'ডেলিভারি হয়েছে'];
    $at = match ($job->status) { 'checking', 'waiting_approval', 'waiting_parts', 'hold' => 1, 'repairing' => 2, 'ready', 'not_repaired' => 3, 'delivered', 'returned' => 4, default => 0 };
    $headline = [
        'received' => 'আপনার ডিভাইস জমা নেওয়া হয়েছে', 'checking' => 'পরীক্ষা করা হচ্ছে', 'waiting_approval' => 'আপনার মতামতের অপেক্ষায়',
        'waiting_parts' => 'পার্টসের অপেক্ষায়', 'repairing' => 'মেরামত চলছে', 'hold' => 'আপাতত থামানো আছে', 'ready' => 'ঠিক হয়েছে, নিয়ে যান',
        'not_repaired' => 'মেরামত করা যায়নি, ডিভাইসটি নিয়ে যান', 'delivered' => 'ডেলিভারি দেওয়া হয়েছে', 'returned' => 'ফেরত দেওয়া হয়েছে',
        'cancelled' => 'জবটি বাতিল করা হয়েছে',
    ][$job->status] ?? '';
    $price = (float) ($job->final_price ?? $job->price);
    $taka = fn ($n) => '৳'.number_format($n, $n == floor($n) ? 0 : 2);
    $time = fn ($v) => \Illuminate\Support\Carbon::parse($v)->format('d/m/Y h:i A');
@endphp
<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $job->job_no }} — {{ $shop }}</title>
<style>
    * { box-sizing: border-box; margin: 0; }
    body { font-family: "Noto Sans Bengali", "Hind Siliguri", Arial, sans-serif; background: #f4f6fa; color: #101828; padding: 16px; line-height: 1.6; }
    main { max-width: 420px; margin: 0 auto; }
    .card { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 16px; margin-bottom: 12px; }
    h1 { font-size: 20px; text-align: center; } .muted { color: #667085; font-size: 14px; text-align: center; }
    .status { font-size: 19px; font-weight: 700; text-align: center; margin: 4px 0 2px; }
    ol { list-style: none; padding: 0; } li { display: flex; gap: 10px; align-items: center; padding: 5px 0; color: #98a2b3; }
    li i { width: 14px; height: 14px; border-radius: 50%; border: 2px solid #d0d5dd; flex: none; }
    li.on { color: #101828; } li.on i { background: #16a34a; border-color: #16a34a; }
    li.now { font-weight: 700; } li.now i { box-shadow: 0 0 0 4px #bbf7d0; }
    dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; } dt { color: #667085; } dd { text-align: right; font-weight: 600; }
    a { color: #2563eb; text-decoration: none; font-weight: 700; }
</style>
</head>
<body>
<main>
    <div class="card">
        <h1>{{ $shop }}</h1>
        @if ($address)<p class="muted">{{ $address }}</p>@endif
    </div>
    <div class="card">
        <p class="muted">জব নং {{ $job->job_no }} · {{ $job->device }}</p>
        <p class="status">{{ $headline }}</p>
    </div>
    @if ($job->status !== 'cancelled')
    <div class="card">
        <ol>
            @foreach (array_values($steps) as $i => $label)
                <li class="{{ $i <= $at ? 'on' : '' }} {{ $i === $at ? 'now' : '' }}"><i></i>{{ $i === 3 && in_array($job->status, ['not_repaired', 'returned']) ? 'মেরামত করা যায়নি' : ($i === 4 && $job->status === 'returned' ? 'ফেরত দেওয়া হয়েছে' : $label) }}</li>
            @endforeach
        </ol>
    </div>
    <div class="card">
        <dl>
            <dt>জমার তারিখ</dt><dd>{{ $time($job->created_at) }}</dd>
            @if (! $closed)<dt>ডেলিভারির সময়</dt><dd>{{ $job->promised_at ? $time($job->promised_at) : 'পরে জানানো হবে' }}</dd>@endif
            <dt>বিল</dt><dd>{{ $taka($price) }}</dd>
            @if (! $closed)
                <dt>অগ্রিম</dt><dd>{{ $taka($advance) }}</dd>
                <dt>বাকি</dt><dd>{{ $taka(max(0, $price - $advance)) }}</dd>
            @endif
        </dl>
    </div>
    @endif
    @if ($phones)
    <div class="card muted">
        জানতে ফোন করুন:
        @foreach ($phones as $p)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $p) }}">{{ $p }}</a>{{ $loop->last ? '' : ', ' }}@endforeach
    </div>
    @endif
</main>
</body>
</html>
