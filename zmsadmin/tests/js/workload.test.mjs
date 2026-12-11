import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../js/page/availabilityDay/widgets/workload.js', import.meta.url), 'utf8');

// workload.js contains JSX, so node evaluates the plain chart functions from the source.

function loadChartModel() {
    const start = source.indexOf('const options =');
    const end = source.indexOf('export const Workload');
    assert.ok(start > 0 && end > start);
    const sandbox = {};
    vm.runInNewContext(
        `${source.slice(start, end)}\nthis.api = { options, transformSlotBucketsToChartData, createWorkloadChart, syncWorkloadChart, destroyWorkloadChart };`,
        sandbox
    );
    return sandbox.api;
}

const {
    options,
    transformSlotBucketsToChartData,
    createWorkloadChart,
    syncWorkloadChart,
    destroyWorkloadChart,
} = loadChartModel();

function buckets(rows) {
    return Object.fromEntries(rows.map(([label, intern, occupiedCount]) => [
        label,
        { intern, occupiedCount },
    ]));
}

function local(value) {
    return JSON.parse(JSON.stringify(value));
}

function dataset(data, label) {
    return local(data).datasets.find((item) => item.label === label);
}

function middayFixture() {
    const now = new Date(2030, 5, 15, 12, 0, 0);
    const timestamp = Math.floor(Date.UTC(2030, 5, 15, 12) / 1000);
    return { now, timestamp };
}

describe('transformSlotBucketsToChartData', () => {
    it('returns no series for an empty day', () => {
        const data = transformSlotBucketsToChartData({}, 1_893_456_000);
        assert.deepEqual(local(data), { labels: [], datasets: [] });
    });

    it('keeps future booked and free slots and drops the empty past series', () => {
        const { now, timestamp } = middayFixture();
        const data = transformSlotBucketsToChartData(buckets([
            ['13:00', '4', 1],
            ['13:30', 2, 2],
        ]), timestamp, now);

        assert.deepEqual(local(data).labels, ['13:00', '13:30']);
        assert.equal(dataset(data, 'Vergangene Slots'), undefined);
        assert.deepEqual(dataset(data, 'Gebuchte Slots').data, [1, 2]);
        assert.deepEqual(dataset(data, 'Gebuchte Slots').backgroundColor, [
            'rgba(255, 99, 132, 0.5)',
            'rgba(255, 99, 132, 0.5)',
        ]);
        assert.deepEqual(dataset(data, 'Freie Slots').data, [3, 0]);
        assert.deepEqual(dataset(data, 'Freie Slots').backgroundColor, ['#CCE0E6', '#CCE0E6']);
    });

    it('shows a past day as grey intern totals', () => {
        const now = new Date(2030, 5, 15, 12, 0, 0);
        const timestamp = Math.floor(Date.UTC(2030, 5, 14, 12) / 1000);
        const data = transformSlotBucketsToChartData(buckets([
            ['09:00', 5, 2],
            ['10:00', 1, 4],
        ]), timestamp, now);

        const normalized = local(data);
        assert.deepEqual(normalized.labels, ['09:00', '10:00']);
        assert.equal(normalized.datasets.length, 1);
        assert.equal(normalized.datasets[0].label, 'Vergangene Slots');
        assert.deepEqual(normalized.datasets[0].data, [5, 1]);
        assert.equal(normalized.datasets[0].backgroundColor, 'rgba(211, 211, 211, 0.5)');
    });

    it('splits the current day into past totals and future booked or free slots', () => {
        const { now, timestamp } = middayFixture();
        const data = transformSlotBucketsToChartData(buckets([
            ['11:00', 5, 2],
            ['13:00', 4, 1],
        ]), timestamp, now);

        assert.deepEqual(dataset(data, 'Vergangene Slots').data, [5, 0]);
        assert.deepEqual(dataset(data, 'Gebuchte Slots').data, [0, 1]);
        assert.deepEqual(dataset(data, 'Gebuchte Slots').backgroundColor, ['rgba(255, 99, 132, 0.5)']);
        assert.deepEqual(dataset(data, 'Freie Slots').data, [0, 3]);
        assert.deepEqual(dataset(data, 'Freie Slots').backgroundColor, ['#CCE0E6']);
    });

    it('clamps overbooked future slots to zero free places', () => {
        const { now, timestamp } = middayFixture();
        const data = transformSlotBucketsToChartData(buckets([
            ['13:00', 1, 3],
        ]), timestamp, now);

        assert.equal(dataset(data, 'Freie Slots'), undefined);
        assert.deepEqual(dataset(data, 'Gebuchte Slots').data, [3]);
    });
});

describe('workload chart options', () => {
    it('keeps the stacked Terminkunden layout', () => {
        assert.equal(options.responsive, true);
        assert.equal(options.maintainAspectRatio, false);
        assert.equal(options.plugins.title.text, 'Terminkunden');
        assert.equal(options.plugins.legend.position, 'top');
        assert.equal(options.scales.x.stacked, true);
        assert.equal(options.scales.y.stacked, true);
        assert.equal(options.scales.y.beginAtZero, true);
    });

    it('labels only full hours on the x axis', () => {
        const scale = { getLabelForValue: (index) => ['09:00', '09:30'][index] };
        const callback = options.scales.x.ticks.callback;
        assert.equal(callback.call(scale, 0), '09:00');
        assert.equal(callback.call(scale, 1), null);
        assert.equal(callback.call({ getLabelForValue: () => undefined }, 0), null);
    });

    it('shows only whole numbers on the y axis', () => {
        const callback = options.scales.y.ticks.callback;
        assert.equal(callback(0), 0);
        assert.equal(callback(2), 2);
        assert.equal(callback(1.5), undefined);
    });
});

describe('workload chart lifecycle', () => {
    function fakeChartType() {
        const live = new Set();
        return class FakeChart {
            constructor(canvas, config) {
                if (live.has(canvas)) {
                    throw new Error('Canvas is already in use');
                }
                live.add(canvas);
                this.canvas = canvas;
                this.config = config;
                this.data = config.data;
                this.updates = 0;
                this.destroyed = false;
            }

            update() {
                this.updates += 1;
            }

            destroy() {
                live.delete(this.canvas);
                this.destroyed = true;
            }
        };
    }

    it('creates a bar chart with a copy of the current data', () => {
        const input = {
            labels: ['13:00'],
            datasets: [{ label: 'Freie Slots', data: [2], backgroundColor: ['#CCE0E6'] }],
        };
        const chart = createWorkloadChart(fakeChartType(), {}, options, input);
        chart.data.datasets[0].data[0] = 9;

        assert.equal(chart.config.type, 'bar');
        assert.equal(chart.config.options, options);
        assert.equal(input.datasets[0].data[0], 2);
        assert.deepEqual(chart.data.labels, ['13:00']);
    });

    it('replaces the series when the chart inputs change', () => {
        const chart = createWorkloadChart(fakeChartType(), {}, options, {
            labels: [],
            datasets: [],
        });
        const next = {
            labels: ['13:00'],
            datasets: [{ label: 'Gebuchte Slots', data: [1], backgroundColor: ['rgba(255, 99, 132, 0.5)'] }],
        };
        syncWorkloadChart(chart, next);
        next.datasets[0].data[0] = 8;

        assert.deepEqual(chart.data.datasets[0].data, [1]);
        assert.equal(chart.updates, 1);
    });

    it('keeps a hidden legend series hidden when its values change', () => {
        const chart = createWorkloadChart(fakeChartType(), {}, options, {
            labels: ['13:00'],
            datasets: [
                { label: 'Gebuchte Slots', data: [1], backgroundColor: ['rgba(255, 99, 132, 0.5)'] },
                { label: 'Freie Slots', data: [3], backgroundColor: ['#CCE0E6'] },
            ],
        });
        const booked = chart.data.datasets[0];
        const free = chart.data.datasets[1];
        booked.hidden = true;

        syncWorkloadChart(chart, {
            labels: ['13:00', '14:00'],
            datasets: [
                { label: 'Gebuchte Slots', data: [4, 1], backgroundColor: ['rgba(255, 99, 132, 0.5)', 'rgba(255, 99, 132, 0.5)'] },
                { label: 'Freie Slots', data: [0, 2], backgroundColor: ['#CCE0E6', '#CCE0E6'] },
            ],
        });

        assert.equal(chart.data.datasets[0], booked);
        assert.equal(booked.hidden, true);
        assert.deepEqual(booked.data, [4, 1]);
        assert.equal(chart.data.datasets[1], free);
        assert.equal(free.hidden, undefined);
        assert.deepEqual(chart.data.labels, ['13:00', '14:00']);
    });

    it('ignores updates and cleanup before a chart exists', () => {
        assert.doesNotThrow(() => syncWorkloadChart(null, { labels: [], datasets: [] }));
        assert.doesNotThrow(() => destroyWorkloadChart(null));
    });

    it('destroys the chart before a strict-mode remount reuses the canvas', () => {
        const Chart = fakeChartType();
        const canvas = {};
        const first = createWorkloadChart(Chart, canvas, options, { labels: ['11:00'], datasets: [] });
        syncWorkloadChart(first, { labels: ['11:00'], datasets: [] });
        destroyWorkloadChart(first);

        const second = createWorkloadChart(Chart, canvas, options, { labels: ['13:00'], datasets: [] });
        syncWorkloadChart(second, {
            labels: ['13:00'],
            datasets: [{ label: 'Freie Slots', data: [4], backgroundColor: ['#CCE0E6'] }],
        });

        assert.equal(first.destroyed, true);
        assert.equal(second.destroyed, false);
        assert.deepEqual(second.data.labels, ['13:00']);
        assert.deepEqual(second.data.datasets[0].data, [4]);
        destroyWorkloadChart(second);
    });
});

describe('Workload component source', () => {
    it('registers BarController and no longer uses react-chartjs-2', () => {
        assert.equal(source.includes('react-chartjs-2'), false);
        assert.match(source, /BarController/);
        assert.match(source, /ChartJS\.register\([\s\S]*BarController/);
        assert.match(source, /destroyWorkloadChart\(chart\)/);
        assert.match(source, /syncWorkloadChart\(chartRef\.current, data\)/);
    });
});
