// Rich text editor for admin fields with data-editor (post / page bodies). Self-hosted TinyMCE (GPL), bundled by Vite.
import tinymce from 'tinymce/tinymce';
import 'tinymce/models/dom';
import 'tinymce/themes/silver';
import 'tinymce/icons/default';
import 'tinymce/skins/ui/oxide/skin.js';
import 'tinymce/skins/ui/oxide/content.js';
import 'tinymce/skins/content/default/content.js';
import 'tinymce/plugins/advlist';
import 'tinymce/plugins/autolink';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/link';
import 'tinymce/plugins/image';
import 'tinymce/plugins/table';
import 'tinymce/plugins/code';
import 'tinymce/plugins/fullscreen';
import 'tinymce/plugins/media';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/wordcount';
import 'tinymce/plugins/autoresize';

const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

document.querySelectorAll('textarea[data-editor]').forEach((el) => {
    // Old posts with calculators keep their <script>/<form> code untouched (shown as a placeholder in the editor).
    const rtl = el.dataset.dir === 'rtl';
    tinymce.init({
        target: el,
        license_key: 'gpl',
        content_css: 'default',
        menubar: 'edit view insert format table tools',
        plugins: 'advlist autolink lists link image table code fullscreen media searchreplace wordcount autoresize',
        toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link image media table | alignleft aligncenter alignright | removeformat | code fullscreen',
        block_formats: 'Paragraph=p; Heading 2=h2; Heading 3=h3; Heading 4=h4; Quote=blockquote',
        min_height: 420,
        max_height: 900,
        autoresize_bottom_margin: 30,
        branding: false,
        promotion: false,
        convert_urls: false,                       // keep links as written (relative internal links)
        directionality: rtl ? 'rtl' : 'ltr',
        valid_elements: '*[*]',                    // don't strip markup the sanitizer allows anyway
        extended_valid_elements: 'script[src|type|async|defer|id],style,form[*],input[*],select[*],option[*],label[*],button[*],iframe[*]',
        valid_children: '+body[style|script],+p[script]',
        protect: [/<script[\s\S]*?<\/script>/gi],
        image_caption: true,
        image_title: true,
        images_upload_url: el.dataset.upload,
        images_upload_credentials: true,
        automatic_uploads: true,
        file_picker_types: 'image',
        images_upload_handler: (blob) => new Promise((resolve, reject) => {
            const data = new FormData();
            data.append('file', blob.blob(), blob.filename());
            fetch(el.dataset.upload, { method: 'POST', body: data, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => r.ok ? r.json() : r.json().then((j) => Promise.reject(j.message || r.statusText)))
                .then((j) => resolve(j.location))
                .catch((e) => reject({ message: 'Upload failed: ' + e, remove: true }));
        }),
        content_style: `
            body { font-family: Manrope, system-ui, sans-serif; font-size: 16px; line-height: 1.65; color: #1e293b; max-width: 760px; margin: 1rem auto; padding: 0 1rem; }
            h2 { font-size: 1.5rem; margin: 1.6em 0 .6em; } h3 { font-size: 1.25rem; margin: 1.4em 0 .5em; }
            img { max-width: 100%; height: auto; border-radius: 8px; } table { border-collapse: collapse; width: 100%; }
            td, th { border: 1px solid #cbd5e1; padding: 6px 10px; } blockquote { border-left: 4px solid #0e7490; margin: 1em 0; padding-left: 1em; color: #475569; }
        `,
        setup: (ed) => ed.on('change input undo redo', () => ed.save()),
    });
});
