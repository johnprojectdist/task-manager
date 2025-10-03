document.addEventListener('DOMContentLoaded', function() {
    // Task comment submission
    document.querySelectorAll('.comment-form').forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const taskId = this.dataset.taskId;
            const comment = formData.get('comment');
            const commentsContainer = document.querySelector(`.comments-list[data-task-id="${taskId}"]`);
            
            try {
                const response = await fetch('/task-manager/modules/tasks/add_comment.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        task_id: taskId,
                        comment: comment
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    // Add new comment to the list
                    const commentElement = document.createElement('div');
                    commentElement.className = 'comment mb-3';
                    commentElement.innerHTML = `
                        <div class="comment-header d-flex justify-content-between mb-2">
                            <div>
                                <strong>${data.comment.user.full_name}</strong>
                                <span class="text-muted ms-2">@${data.comment.user.username}</span>
                            </div>
                            <small class="text-muted">${data.comment.created_at}</small>
                        </div>
                        <div class="comment-body">
                            ${data.comment.comment}
                        </div>
                    `;
                    
                    if (commentsContainer.firstChild) {
                        commentsContainer.insertBefore(commentElement, commentsContainer.firstChild);
                    } else {
                        commentsContainer.appendChild(commentElement);
                    }
                    
                    // Clear the form
                    this.reset();
                    
                    // Show success message
                    showAlert('Comment added successfully', 'success');
                } else {
                    showAlert(data.message || 'Error adding comment', 'danger');
                }
            } catch (error) {
                console.error('Error:', error);
                showAlert('An error occurred. Please try again.', 'danger');
            }
        });
    });
    
    // File upload handling
    document.querySelectorAll('.file-upload-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const taskId = this.dataset.taskId;
            const projectId = this.dataset.projectId;
            const filesContainer = document.querySelector(`.files-container[data-task-id="${taskId}"]`) || 
                                  document.querySelector(`.files-container[data-project-id="${projectId}"]`);
            
            fetch('/task-manager/modules/files/upload.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Add new file to the list
                    const fileElement = document.createElement('div');
                    fileElement.className = 'file-item d-flex justify-content-between align-items-center mb-2 p-2 border rounded';
                    fileElement.innerHTML = `
                        <div>
                            <i class="bi bi-file-earmark"></i>
                            <a href="/task-manager/modules/files/download.php?id=${data.file.id}" class="ms-2">${data.file.name}</a>
                            <small class="text-muted d-block">${data.file.size} - ${data.file.uploaded_at}</small>
                        </div>
                        <a href="/task-manager/modules/files/download.php?id=${data.file.id}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-download"></i>
                        </a>
                    `;
                    
                    if (filesContainer) {
                        filesContainer.prepend(fileElement);
                    }
                    
                    // Clear the form
                    this.reset();
                    
                    // Show success message
                    showAlert('File uploaded successfully', 'success');
                } else {
                    showAlert(data.message || 'Error uploading file', 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showAlert('An error occurred. Please try again.', 'danger');
            });
        });
    });
    
    // Task status update
    document.querySelectorAll('.task-status-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const taskId = this.dataset.taskId;
            const status = this.checked ? 'completed' : 'todo';
            
            fetch('/task-manager/modules/tasks/update_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    task_id: taskId,
                    status: status
                })
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    this.checked = !this.checked; // Revert toggle if failed
                    showAlert(data.message || 'Error updating task status', 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                this.checked = !this.checked;
                showAlert('An error occurred. Please try again.', 'danger');
            });
        });
    });
    
    // Helper function to show alerts
    function showAlert(message, type) {
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-dismissible fade show`;
        alert.role = 'alert';
        alert.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        const container = document.querySelector('.alerts-container') || document.body;
        container.prepend(alert);
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            alert.classList.remove('show');
            setTimeout(() => alert.remove(), 150);
        }, 5000);
    }
});