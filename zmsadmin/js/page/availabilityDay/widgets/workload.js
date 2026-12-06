import React, { useEffect, useRef } from 'react';
import {
    Chart as ChartJS,
    BarController,
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
} from 'chart.js';

ChartJS.register(
    BarController,
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend
);

const options = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            position: 'top',
        },
        title: {
            display: true,
            text: 'Terminkunden',
        },
    },
    scales: {
        x: {
            stacked: true,
            grid: {
                display: false,
            },
            barPercentage: 1,
            categoryPercentage: 1,
            ticks: {
                callback: function (val) {
                    // Assuming this is your previously configured x-axis callback
                    const label = this.getLabelForValue(val);
                    if (label && label.endsWith(':00')) {
                        return label;
                    } else {
                        return null;
                    }
                }
            }
        },
        y: {
            stacked: true,
            beginAtZero: true,
            grid: {
                display: false,
            },
            ticks: {
                stepSize: 1,
                callback: function (value) {
                    if (value % 1 === 0) {
                        return value;
                    }
                }
            }
        },
    },
};

function copyChartData(data) {
    return {
        labels: data.labels.slice(),
        datasets: data.datasets.map((dataset) => ({
            ...dataset,
            data: dataset.data.slice(),
            backgroundColor: Array.isArray(dataset.backgroundColor)
                ? dataset.backgroundColor.slice()
                : dataset.backgroundColor,
        })),
    };
}

function transformSlotBucketsToChartData(slotBuckets, timestamp, now = new Date()) {
    const dayDate = new Date(timestamp * 1000);
    const dayString = dayDate.toISOString().split('T')[0];
    const labels = Object.keys(slotBuckets);

    const datasets = {
        past: {
            label: 'Vergangene Slots',
            data: new Array(labels.length).fill(0),
            backgroundColor: 'rgba(211, 211, 211, 0.5)',
        },
        occupied: {
            label: 'Gebuchte Slots',
            data: [],
            backgroundColor: [],
        },
        available: {
            label: 'Freie Slots',
            data: [],
            backgroundColor: [],
        },
    };

    labels.forEach((label, index) => {
        const slot = slotBuckets[label];
        const totalInternSlots = parseInt(slot.intern, 10);
        const occupiedSlots = parseInt(slot.occupiedCount, 10);
        const availableSlots = Math.max(0, totalInternSlots - occupiedSlots);

        const slotDateTime = new Date(`${dayString}T${label}:00`);
        const isPast = slotDateTime < now;

        if (isPast) {
            datasets.past.data[index] = totalInternSlots;
            datasets.available.data.push(0);
            datasets.occupied.data.push(0);
        } else {
            datasets.available.data.push(availableSlots);
            datasets.occupied.data.push(occupiedSlots);
            datasets.available.backgroundColor.push('#CCE0E6');
            datasets.occupied.backgroundColor.push('rgba(255, 99, 132, 0.5)');
        }
    });

    const finalDatasets = Object.values(datasets).filter(dataset => dataset.data.some(value => value > 0));

    return {
        labels,
        datasets: finalDatasets,
    };
}

function createWorkloadChart(Chart, canvas, chartOptions, data) {
    return new Chart(canvas, {
        type: 'bar',
        data: copyChartData(data),
        options: chartOptions,
    });
}

function reuseDataset(currentByLabel, dataset) {
    return Object.assign(currentByLabel.get(dataset.label) ?? {}, dataset);
}

function syncWorkloadChart(chart, data) {
    if (!chart) {
        return;
    }
    const next = copyChartData(data);
    const currentByLabel = new Map(chart.data.datasets.map((dataset) => [dataset.label, dataset]));
    chart.data.labels = next.labels;
    chart.data.datasets = next.datasets.map((dataset) => reuseDataset(currentByLabel, dataset));
    chart.update();
}

function destroyWorkloadChart(chart) {
    if (!chart) {
        return;
    }
    chart.destroy();
}

export const Workload = ({ slotBuckets, timestamp }) => {
    const canvasRef = useRef(null);
    const chartRef = useRef(null);
    const data = transformSlotBucketsToChartData(slotBuckets || {}, timestamp);
    const dataRef = useRef(data);
    dataRef.current = data;

    useEffect(() => {
        const chart = createWorkloadChart(ChartJS, canvasRef.current, options, dataRef.current);
        chartRef.current = chart;
        return () => {
            destroyWorkloadChart(chart);
            chartRef.current = null;
        };
    }, []);

    useEffect(() => {
        syncWorkloadChart(chartRef.current, data);
    });

    return (
        <div style={{ height: '300px', width: '100%' }}>
            <canvas ref={canvasRef} role="img" />
        </div>
    );
};
