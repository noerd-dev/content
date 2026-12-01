import '../css/content-editor.css';
import { documentEditor } from './document/document-editor.js';

/*
 | The content document editor bundle. Loaded by <x-content::editor-assets> through
 | Livewire's @assets — possibly after Alpine started (a detail opened as a
 | modal), so the component is registered right away when Alpine exists and
 | on alpine:init otherwise.
 */
function register() {
    if (!window.Alpine || window.__contentDocumentEditorRegistered) {
        return;
    }
    window.__contentDocumentEditorRegistered = true;
    window.Alpine.data('contentDocumentEditor', documentEditor);
}

register();
document.addEventListener('alpine:init', register);
