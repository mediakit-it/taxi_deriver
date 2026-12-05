@extends('admin.master')

@section('content')
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h2>Отчёт по водителям</h2>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('reports.index') }}" class="row mb-4">
                    <div class="col-sm-12 col-md-4">
                        <label class="form-label text-muted">Период с:</label>
                        <input type="date" class="form-control" name="from" value="{{ $from->format('Y-m-d') }}">
                    </div>
                    <div class="col-sm-12 col-md-4">
                        <label class="form-label text-muted">по:</label>
                        <input type="date" class="form-control" name="to" value="{{ $to->format('Y-m-d') }}">
                    </div>
                    <div class="col-sm-12 col-md-4 d-flex align-items-end gap-2">
                        <button class="btn btn-primary" type="submit">Показать</button>
                        <a class="btn btn-outline-primary" href="{{ route('reports.export', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Выгрузить CSV</a>
                    </div>
                </form>

                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>Водитель</th>
                            <th>Телефон</th>
                            <th>Комиссия, %</th>
                            <th>Заказов</th>
                            <th>Выручка</th>
                            <th>Комиссия службы</th>
                            <th>Заработок водителя</th>
                            <th>На линии</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['phone'] }}</td>
                                <td>{{ $row['commission_percent'] }}</td>
                                <td>{{ $row['orders'] }}</td>
                                <td>{{ number_format($row['revenue'], 2, ',', ' ') }}</td>
                                <td>{{ number_format($row['commission'], 2, ',', ' ') }}</td>
                                <td>{{ number_format($row['earning'], 2, ',', ' ') }}</td>
                                <td>{{ intdiv($row['online_minutes'], 60) }} ч {{ str_pad((string) ($row['online_minutes'] % 60), 2, '0', STR_PAD_LEFT) }} мин</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted">Завершённых заказов за период нет</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">Итого</th>
                            <th>{{ $totals['orders'] }}</th>
                            <th>{{ number_format($totals['revenue'], 2, ',', ' ') }}</th>
                            <th>{{ number_format($totals['commission'], 2, ',', ' ') }}</th>
                            <th>{{ number_format($totals['earning'], 2, ',', ' ') }}</th>
                            <th>{{ intdiv($totals['online_minutes'], 60) }} ч {{ str_pad((string) ($totals['online_minutes'] % 60), 2, '0', STR_PAD_LEFT) }} мин</th>
                        </tr>
                    </tfoot>
                </table>
                <p class="text-muted">Комиссия заказа фиксируется в момент его завершения по проценту водителя на тот момент (индивидуальный процент водителя или общий из настроек), поэтому итоги не меняются при последующих правках процентов.</p>
            </div>
        </div>
    </div>
@endsection
