const INLINE_TOOLBAR_ITEMS = ['bold', 'italic', 'underline', 'link', 'cite', 'textColor'];

// The core upload routes (ImageUploadController). The file endpoint is shared by the image,
// gallery and carousel tools; the URL endpoint downloads a pasted image URL. Every editor gets
// them unless the caller passes its own imageEndpoints.
const IMAGE_UPLOAD_ENDPOINT = '/admin/images/upload';
const IMAGE_FETCH_ENDPOINT = '/admin/images/fetch';

const createImageTool = (imageEndpoints) => ({
    class: ImageTool,
    config: {
        endpoints: {
            byFile: imageEndpoints?.byFile ?? IMAGE_UPLOAD_ENDPOINT,
            byUrl: imageEndpoints?.byUrl ?? IMAGE_FETCH_ENDPOINT,
        },
    },
});

// Plugins and themes change an editor's tools by adding functions to
// window.THEATRECMS_EDITORJS_TOOL_FILTERS, from a classic script printed through the
// theatrecms/admin_head filter (it runs before this module). Each is called as
// filter(tools, { scope, holder }) and returns the tools object (or changes it in place):
// once with scope 'column', the tools inside every column of a columns block, and once
// with scope 'editor', the editor's own tools. To replace a block's tool everywhere, change
// it in both, e.g. `if (tools.quote) tools.quote = { ...tools.quote, class: MyQuote };`.
// See documentation/Theme/hooks.md.
const applyToolFilters = (tools, context) => (window.THEATRECMS_EDITORJS_TOOL_FILTERS || [])
    .reduce((filtered, filter) => filter(filtered, context) ?? filtered, tools);

export function buildEditorJsConfig({ holder, data, placeholder, imageEndpoints } = {}) {
    if (!holder) {
        throw new Error('EditorJS config requires a holder ID.');
    }

    const paragraphConfig = {
        inlineToolbar: INLINE_TOOLBAR_ITEMS,
        config: {
            preserveBlank: true,
        },
    };

    const colorPaletteConfig = {
        colorPalette: window.THEATRECMS_COLOR_PALETTE || [],
    };

    // The text blocks and their inline tools, shared by the editor and every column inside a
    // columns block so both offer the same formatting.
    const textTools = {
        paragraph: paragraphConfig,
        header: {
            class: Header,
            inlineToolbar: true,
        },
        list: {
            class: EditorjsList,
            inlineToolbar: true,
        },
        quote: {
            class: Quote,
            inlineToolbar: true,
        },
        underline: {
            class: Underline,
        },
        cite: {
            class: Cite,
        },
        // Text color inline tool (text-color-tool.js), offering the theme's palette.
        textColor: {
            class: TextColorTool,
            config: colorPaletteConfig,
        },
    };

    const columnTools = applyToolFilters({ ...textTools }, { scope: 'column', holder });

    const tools = applyToolFilters({
        ...textTools,
        columns: {
            class: editorjsColumns,
            config: {
                // Each column is its own EditorJS instance with only these tools. Every
                // inline tool named in an inlineToolbar (paragraphConfig's INLINE_TOOLBAR_ITEMS)
                // must be among them: a missing one makes the column's save() fail, and the
                // column is stored as null with its content lost.
                tools: columnTools,
                EditorJsLibrary: EditorJS //ref EditorJS - This means only one global thing
            }
        },
        image: createImageTool(imageEndpoints),
        linkTool: {
            class: LinkTool,
            config: {
                endpoint: '/admin/link-preview/fetch',
            },
        },
        table: {
            class: Table,
            inlineToolbar: true,
        },
        callout: {
            class: Callout,
            inlineToolbar: INLINE_TOOLBAR_ITEMS,
            config: colorPaletteConfig,
        },
        sponsorBlock: {
            class: SponsorBlock,
        },
        ctaCard: {
            class: CtaCard,
            inlineToolbar: INLINE_TOOLBAR_ITEMS,
        },
        scheduleBlock: {
            class: ScheduleBlock,
        },
        imageGallery: {
            class: ImageGallery,
            config: {
                uploadEndpoint: IMAGE_UPLOAD_ENDPOINT,
            },
        },
        carousel: {
            class: Carousel,
            config: {
                uploadEndpoint: IMAGE_UPLOAD_ENDPOINT,
            },
        },
        textVariant: {
            class: TextVariantTune,
        },
    }, { scope: 'editor', holder });

    // Tell the form holding this editor that its content changed, for the sticky edit
    // header's unsaved-changes tracking (edit-header.js). The editor's content only reaches
    // a form field on save, so the form can't see these edits itself. Changes made while the
    // editor renders its initial data are ignored.
    let ready = false;
    const config = {
        holder,
        tools,
        onReady: () => {
            ready = true;
        },
        onChange: () => {
            if (ready) {
                document.getElementById(holder)?.closest('form')?.dispatchEvent(new Event('edit-form:dirty'));
            }
        },
    };

    if (data !== undefined && data !== null) {
        config.data = data;
    }

    if (placeholder !== undefined && placeholder !== null) {
        config.placeholder = placeholder;
    }

    return config;
}
