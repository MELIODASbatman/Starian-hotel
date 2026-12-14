// ------------------------------------
// KITCHEN STOCK FINANCIAL CHARTS
// ------------------------------------

document.addEventListener("DOMContentLoaded", function () {
  // Get chart data supplied by PHP
  const chartData = window.chefStockChartData;

  if (!chartData) {
    console.error("Kitchen stock chart data is missing.");
    return;
  }

  // --------------------------------
  // STOCK VALUE BY CATEGORY
  // --------------------------------

  const categoryCanvas = document.getElementById("categoryValueChart");

  if (categoryCanvas) {
    new Chart(categoryCanvas, {
      type: "doughnut",

      data: {
        labels: chartData.categoryLabels,

        datasets: [
          {
            label: "Stock Value (KSh)",
            data: chartData.categoryValues,
            backgroundColor: [
              "#e67e22",
              "#17243a",
              "#f1c40f",
              "#3498db",
              "#27ae60",
              "#9b59b6",
              "#e74c3c",
            ],
            borderWidth: 2,
            borderColor: "#ffffff",
          },
        ],
      },

      options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
          legend: {
            position: "bottom",
          },
        },
      },
    });
  }

  // --------------------------------
  // TOP 5 VALUABLE INGREDIENTS
  // --------------------------------

  const ingredientCanvas = document.getElementById("ingredientValueChart");

  if (ingredientCanvas) {
    new Chart(ingredientCanvas, {
      type: "bar",

      data: {
        labels: chartData.ingredientLabels,

        datasets: [
          {
            label: "Stock Value (KSh)",
            data: chartData.ingredientValues,
            backgroundColor: "#e67e22",
            borderRadius: 6,
            borderSkipped: false,
          },
        ],
      },

      options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: "y",

        plugins: {
          legend: {
            display: false,
          },
        },

        scales: {
          x: {
            beginAtZero: true,
          },
        },
      },
    });
  }

  // --------------------------------
  // KITCHEN STOCK VALUE TREND
  // --------------------------------

  const trendCanvas = document.getElementById("stockValueTrendChart");

  if (trendCanvas) {
    new Chart(trendCanvas, {
      type: "line",

      data: {
        labels: chartData.stockTrendLabels,

        datasets: [
          {
            label: "Estimated Stock Value (KSh)",
            data: chartData.stockTrendValues,
            borderColor: "#e67e22",
            backgroundColor: "rgba(230, 126, 34, 0.12)",
            borderWidth: 3,
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 6,
            pointBackgroundColor: "#e67e22",
          },
        ],
      },

      options: {
        responsive: true,
        maintainAspectRatio: false,

        interaction: {
          intersect: false,
          mode: "index",
        },

        plugins: {
          legend: {
            display: true,
            position: "top",
          },

          tooltip: {
            callbacks: {
              label: function (context) {
                return (
                  "Estimated Value: KSh " +
                  Number(context.raw).toLocaleString("en-KE", {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                  })
                );
              },
            },
          },
        },

        scales: {
          y: {
            beginAtZero: true,

            ticks: {
              callback: function (value) {
                return "KSh " + Number(value).toLocaleString("en-KE");
              },
            },
          },
        },
      },
    });
  }
});
