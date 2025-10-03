document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Task completion toggle
    document.querySelectorAll('.task-complete-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const taskId = this.dataset.taskId;
            const isComplete = this.checked;
            
            fetch('/task-manager/modules/tasks/update_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `task_id=${taskId}&status=${isComplete ? 'completed' : 'todo'}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const taskItem = this.closest('.task-item');
                    if (isComplete) {
                        taskItem.classList.add('completed');
                    } else {
                        taskItem.classList.remove('completed');
                    }
                } else {
                    this.checked = !isComplete; // Revert checkbox if failed
                    alert(data.message || 'Error updating task status');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                this.checked = !isComplete;
                alert('An error occurred. Please try again.');
            });
        });
    });

    // Mark notification as read when clicked
    document.querySelectorAll('.notification-item').forEach(item => {
        item.addEventListener('click', function() {
            const notificationId = this.dataset.notificationId;
            
            if (!this.classList.contains('read')) {
                fetch('/task-manager/modules/notifications/mark_read.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `notification_id=${notificationId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        this.classList.add('read');
                        updateUnreadCount();
                    }
                })
                .catch(error => console.error('Error:', error));
            }
        });
    });

    // Update unread notification count
    function updateUnreadCount() {
        fetch('/task-manager/modules/notifications/unread_count.php')
            .then(response => response.json())
            .then(data => {
                const badge = document.querySelector('.notification-badge');
                if (badge) {
                    if (data.count > 0) {
                        badge.textContent = data.count;
                        badge.style.display = 'inline-block';
                    } else {
                        badge.style.display = 'none';
                    }
                }
            });
    }

    // Auto-update notifications every 30 seconds
    setInterval(updateUnreadCount, 30000);

    // Task priority color coding
    document.querySelectorAll('.task-priority').forEach(element => {
        const priority = element.textContent.toLowerCase();
        element.classList.add(
            priority === 'high' ? 'bg-danger' : 
            priority === 'medium' ? 'bg-warning' : 'bg-success'
        );
    });

    // Due date warnings
    document.querySelectorAll('.task-due-date').forEach(element => {
        const dueDate = new Date(element.dataset.dueDate);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        if (dueDate < today && !element.closest('.task-item').querySelector('.task-complete-toggle').checked) {
            element.classList.add('text-danger');
            element.innerHTML += ' <span class="badge bg-danger">Overdue</span>';
        } else if ((dueDate - today) / (1000 * 60 * 60 * 24) <= 2) {
            element.classList.add('text-warning');
        }
    });

    // Dynamic due date field
    const dueDateField = document.getElementById('due_date');
    if (dueDateField) {
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        dueDateField.min = now.toISOString().slice(0, 16);
    }

    // Project selection change handler
    const projectSelect = document.getElementById('project_id');
    const memberSelect = document.getElementById('assigned_to');
    
    if (projectSelect && memberSelect) {
        projectSelect.addEventListener('change', function() {
            const projectId = this.value;
            
            if (projectId) {
                fetch(`/task-manager/modules/projects/get_members.php?project_id=${projectId}`)
                    .then(response => response.json())
                    .then(data => {
                        memberSelect.innerHTML = '<option value="">Select Team Member</option>';
                        data.forEach(member => {
                            const option = document.createElement('option');
                            option.value = member.id;
                            option.textContent = member.full_name;
                            memberSelect.appendChild(option);
                        });
                    })
                    .catch(error => console.error('Error:', error));
            } else {
                memberSelect.innerHTML = '<option value="">Select Team Member</option>';
            }
        });
    }
});

// Helper function for form submissions
async function submitForm(form, successCallback) {
    const formData = new FormData(form);
    const response = await fetch(form.action, {
        method: 'POST',
        body: formData
    });
    
    const result = await response.json();
    
    if (result.success) {
        if (successCallback) successCallback(result);
    } else {
        alert(result.message || 'An error occurred');
    }
    
    return result;
}