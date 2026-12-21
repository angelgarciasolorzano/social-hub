import { Chart } from "chart.js/auto";

interface ReportChart {
  type: "line" | "bar";
  labels: string[];
  series: { name: string; values: number[]; muted?: boolean }[];
  unit: string | null;
}

declare global {
  interface Window {
    reportChartsReady?: boolean;
  }
}

/** The colors of the series, in order. They can be told apart with color blindness. */
const SERIES_COLORS = ["#257de0", "#d9541e", "#009a7b"];

/** The color of a series that counts something that did not happen. */
const MUTED_COLOR = "#9ca3af";

Chart.defaults.animation = false;
Chart.defaults.devicePixelRatio = 3;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.locale = document.documentElement.lang;
Chart.defaults.color = "#4b5563";
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.font.size = 10;

function drawChart(canvas: HTMLCanvasElement): void {
  const chart = JSON.parse(canvas.dataset["chart"] ?? "") as ReportChart;
  const stacked = chart.type === "bar";

  new Chart(canvas, {
    type: chart.type,
    data: {
      labels: chart.labels,
      datasets: chart.series.map((series, index) => {
        const color = series.muted ? MUTED_COLOR : SERIES_COLORS[index];

        return {
          label: series.name,
          data: series.values,
          backgroundColor: color,
          borderColor: color,
          borderWidth: stacked ? 0 : 2,
          pointRadius: 0,
        };
      }),
    },
    options: {
      plugins: {
        legend: {
          display: chart.series.length > 1,
          align: "start",
          labels: { boxWidth: 10, boxHeight: 10 },
        },
      },
      scales: {
        x: { stacked, grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 16 } },
        y: {
          stacked,
          beginAtZero: true,
          border: { display: false },
          grid: { color: "#e5e7eb" },
          ticks: { maxTicksLimit: 6 },
          title: { display: chart.unit !== null, text: chart.unit ?? "" },
        },
      },
    },
  });
}

document.querySelectorAll<HTMLCanvasElement>("canvas[data-chart]").forEach(drawChart);

// PdfReportRenderer waits for this before it prints.
window.reportChartsReady = true;
