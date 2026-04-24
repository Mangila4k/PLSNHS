/* ========================================
   FILE PREVIEW MODAL JAVASCRIPT - REGISTRAR PANEL
   Author: PLNHS
   Description: Modal functionality for file preview in registrar view
======================================== */

// Wait for DOM to be ready
document.addEventListener('DOMContentLoaded', function() {
    initFilePreviewModal();
});

function initFilePreviewModal() {
    const modal = document.getElementById('filePreviewModal');
    const modalBody = document.getElementById('modalBody');
    const modalFileName = document.getElementById('modalFileName');
    const downloadBtn = document.getElementById('downloadFileBtn');
    const closeButtons = document.querySelectorAll('.file-modal-close, .file-modal-close-footer');
    
    if (!modal) return;
    
    // Get all view buttons/links and attach click events
    // Look for links with class 'modal-trigger', 'view-doc-link', or 'document-link'
    const viewTriggers = document.querySelectorAll('.modal-trigger, .view-doc-link, .document-link');
    
    viewTriggers.forEach(trigger => {
        // Remove existing event listeners by cloning
        const newTrigger = trigger.cloneNode(true);
        trigger.parentNode.replaceChild(newTrigger, trigger);
        
        newTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            // Get file URL from data-file-url attribute or href
            let fileUrl = this.getAttribute('data-file-url');
            if (!fileUrl) {
                fileUrl = this.getAttribute('href');
            }
            if (fileUrl && fileUrl !== '#') {
                openFileModal(fileUrl);
            }
        });
    });
    
    // Close modal when clicking close buttons
    closeButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            closeModal();
        });
    });
    
    // Close modal when clicking outside
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            closeModal();
        }
    });
    
    // Close modal on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.style.display === 'block') {
            closeModal();
        }
    });
    
    function openFileModal(fileUrl) {
        // Show modal
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
        
        // Extract filename from URL
        const fileName = decodeURIComponent(fileUrl.split('/').pop());
        modalFileName.textContent = fileName || 'File Preview';
        
        // Set download link
        downloadBtn.href = fileUrl;
        
        // Load file
        loadFile(fileUrl);
    }
    
    function loadFile(fileUrl) {
        // Show loading state
        modalBody.innerHTML = `
            <div class="file-loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Loading file...</p>
            </div>
        `;
        
        // Get file extension
        const extension = getFileExtension(fileUrl);
        const fileType = getFileType(extension);
        
        // Handle different file types
        switch(fileType) {
            case 'image':
                loadImage(fileUrl);
                break;
            case 'pdf':
                loadPDF(fileUrl);
                break;
            case 'video':
                loadVideo(fileUrl);
                break;
            case 'audio':
                loadAudio(fileUrl);
                break;
            case 'document':
                loadDocument(fileUrl, extension);
                break;
            case 'text':
                loadText(fileUrl);
                break;
            default:
                showUnsupportedError(extension);
        }
    }
    
    function getFileExtension(filename) {
        return filename.split('.').pop().toLowerCase();
    }
    
    function getFileType(extension) {
        const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico'];
        const pdfExts = ['pdf'];
        const videoExts = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'flv'];
        const audioExts = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'];
        const docExts = ['doc', 'docx'];
        const xlsExts = ['xls', 'xlsx'];
        const pptExts = ['ppt', 'pptx'];
        const textExts = ['txt', 'csv', 'json', 'xml', 'html', 'htm', 'css', 'js', 'php'];
        
        if (imageExts.includes(extension)) return 'image';
        if (pdfExts.includes(extension)) return 'pdf';
        if (videoExts.includes(extension)) return 'video';
        if (audioExts.includes(extension)) return 'audio';
        if ([...docExts, ...xlsExts, ...pptExts].includes(extension)) return 'document';
        if (textExts.includes(extension)) return 'text';
        return 'unknown';
    }
    
    function loadImage(fileUrl) {
        const img = new Image();
        img.onload = function() {
            modalBody.innerHTML = `
                <div class="file-image-viewer">
                    <img src="${fileUrl}" alt="Image Preview">
                </div>
            `;
        };
        img.onerror = function() {
            showError('Failed to load image. The file may be corrupted or in an unsupported format.');
        };
        img.src = fileUrl;
    }
    
    function loadPDF(fileUrl) {
        modalBody.innerHTML = `
            <iframe class="file-pdf-viewer" src="${fileUrl}" frameborder="0">
                <p>Your browser cannot display PDF files. <a href="${fileUrl}" download>Download the PDF</a> instead.</p>
            </iframe>
        `;
        
        const iframe = modalBody.querySelector('iframe');
        iframe.onerror = function() {
            showError('Failed to load PDF. Please try downloading the file instead.');
        };
    }
    
    function loadVideo(fileUrl) {
        modalBody.innerHTML = `
            <div class="file-video-viewer">
                <video controls autoplay>
                    <source src="${fileUrl}" type="video/mp4">
                    Your browser does not support the video tag.
                </video>
            </div>
        `;
        
        const video = modalBody.querySelector('video');
        video.onerror = function() {
            showError('Failed to load video. The file may be corrupted or in an unsupported format.');
        };
    }
    
    function loadAudio(fileUrl) {
        modalBody.innerHTML = `
            <div class="file-audio-viewer">
                <i class="fas fa-headphones"></i>
                <h3>Audio File</h3>
                <audio controls autoplay>
                    <source src="${fileUrl}" type="audio/mpeg">
                    Your browser does not support the audio element.
                </audio>
                <p style="margin-top: 20px; font-size: 12px; color: #64748b;">Click download to save the file</p>
            </div>
        `;
        
        const audio = modalBody.querySelector('audio');
        audio.onerror = function() {
            showError('Failed to load audio. The file may be corrupted or in an unsupported format.');
        };
    }
    
    function loadDocument(fileUrl, extension) {
        const iconMap = {
            'doc': 'fa-file-word',
            'docx': 'fa-file-word',
            'xls': 'fa-file-excel',
            'xlsx': 'fa-file-excel',
            'ppt': 'fa-file-powerpoint',
            'pptx': 'fa-file-powerpoint'
        };
        
        const icon = iconMap[extension] || 'fa-file-alt';
        const typeName = {
            'doc': 'Word Document',
            'docx': 'Word Document',
            'xls': 'Excel Spreadsheet',
            'xlsx': 'Excel Spreadsheet',
            'ppt': 'PowerPoint Presentation',
            'pptx': 'PowerPoint Presentation'
        }[extension] || 'Document';
        
        modalBody.innerHTML = `
            <div class="file-doc-viewer">
                <i class="fas ${icon}"></i>
                <h3>${typeName}</h3>
                <p>This file type cannot be previewed directly in the browser.</p>
                <p>Please download the file to view its contents.</p>
                <p class="file-view-note">
                    <i class="fas fa-info-circle"></i> 
                    You can open this file with Microsoft Office, LibreOffice, or Google Docs.
                </p>
            </div>
        `;
    }
    
    function loadText(fileUrl) {
        fetch(fileUrl)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to load text file');
                }
                return response.text();
            })
            .then(text => {
                let displayText = text;
                let truncated = false;
                if (text.length > 10000) {
                    displayText = text.substring(0, 10000);
                    truncated = true;
                }
                
                modalBody.innerHTML = `
                    <div class="file-text-viewer">
                        <pre>${escapeHtml(displayText)}</pre>
                        ${truncated ? '<p style="margin-top: 10px; font-size: 12px; color: #64748b; text-align: center;">Showing first 10,000 characters. Download the file to see full content.</p>' : ''}
                    </div>
                `;
            })
            .catch(error => {
                console.error('Error loading text file:', error);
                showError('Failed to load text file. The file may be too large or inaccessible.');
            });
    }
    
    function showUnsupportedError(extension) {
        showError(`File type ".${extension}" cannot be previewed. Please download the file to view it.`);
    }
    
    function showError(message) {
        modalBody.innerHTML = `
            <div class="file-error">
                <i class="fas fa-exclamation-triangle"></i>
                <p>${escapeHtml(message)}</p>
                <p class="file-error-details">
                    <i class="fas fa-info-circle"></i> 
                    Click the download button below to save the file to your computer.
                </p>
            </div>
        `;
    }
    
    function closeModal() {
        modal.style.display = 'none';
        document.body.style.overflow = '';
        modalBody.innerHTML = `
            <div class="file-loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Loading file...</p>
            </div>
        `;
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize modal when page loads
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFilePreviewModal);
} else {
    initFilePreviewModal();
}