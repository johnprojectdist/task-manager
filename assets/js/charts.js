// General chart configuration
function configureChartDefaults() {
    Chart.defaults.font.family = "'Segoe UI', Tahoma, Geneva, Verdana, sans-serif";
    Chart.defaults.color = '#6c757d';
    Chart.defaults.borderColor = 'rgba(0, 0, 0, 0.1)';
    Chart.defaults.plugins.legend.display = true;
    Chart.defaults.plugins.legend.position = 'bottom';
    Chart.defaults.plugins.tooltip.backgroundColor = '#343a40';
    Chart.defaults.plugins.tooltip.cornerRadius = 4;
    Chart.defaults.plugins.tooltip.displayColors = true;
    Chart.defaults.plugins.tooltip.mode = 'index';
    Chart.defaults.plugins.tooltip.intersect = false;
}

document.addEventListener('DOMContentLoaded', function() {
    configureChartDefaults();
    
    // Initialize all charts on the page
    document.querySelectorAll('canvas').forEach(canvas => {
        const chartId = canvas.id;
        if (chartId && !window[chartId]) {
            const ctx = canvas.getContext('2d');
            const config = JSON.parse(canvas.dataset.config || '{}');
            
            if (Object.keys(config).length > 0) {
                window[chartId] = new Chart(ctx, config);
            }
        }
    });
    
    // Dashboard specific charts
    if (document.getElementById('taskStatusChart')) {
        // Only initialize if hidden metric inputs exist; otherwise, dashboard inline script will handle it
        const hasMetrics = document.getElementById('completedCount') && document.getElementById('pendingCount') && document.getElementById('overdueCount') && document.getElementById('inProgressCount');
        if (hasMetrics) {
            initializeDashboardCharts();
        }
    }
});

function initializeDashboardCharts() {
    // Task Status Chart
    const statusCtx = document.getElementById('taskStatusChart').getContext('2d');
    const statusChart = new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Completed', 'Pending', 'Overdue', 'In Progress'],
            datasets: [{
                data: [
                    parseInt(document.getElementById('completedCount').value),
                    parseInt(document.getElementById('pendingCount').value),
                    parseInt(document.getElementById('overdueCount').value),
                    parseInt(document.getElementById('inProgressCount').value)
                ],
                backgroundColor: [
                    '#28a745',
                    '#ffc107',
                    '#dc3545',
                    '#007bff'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });
    
    // Productivity Trend Chart
    const trendCtx = document.getElementById('productivityChart').getContext('2d');
    const trendChart = new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: JSON.parse(document.getElementById('trendLabels').value),
            datasets: [{
                label: 'Productivity Trend',
                data: JSON.parse(document.getElementById('trendData').value),
                backgroundColor: 'rgba(0, 123, 255, 0.2)',
                borderColor: 'rgba(0, 123, 255, 1)',
                borderWidth: 2,
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    title: {
                        display: true,
                        text: 'Productivity Score'
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'Week'
                    }
                }
            }
        }
    });
}

// Function to update charts with new data
function updateChart(chartId, newData) {
    if (window[chartId]) {
        window[chartId].data = newData;
        window[chartId].update();
    }
}

// Export chart as image
function exportChartAsImage(chartId, fileName = 'chart') {
    if (window[chartId]) {
        const link = document.createElement('a');
        link.download = `${fileName}.png`;
        link.href = window[chartId].toBase64Image();
        link.click();
    }
}