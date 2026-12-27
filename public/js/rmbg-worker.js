import { AutoModel, AutoProcessor, RawImage, env } from 'https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.4.0/+esm';

env.allowLocalModels = false;

let modelPromise = null;
let cachedModel = null;
let cachedProcessor = null;

function postProgress(percent, label, subtitle) {
    self.postMessage({
        type: 'progress',
        percent,
        label,
        subtitle,
    });
}

async function ensureModelReady() {
    if (cachedModel && cachedProcessor) {
        return { model: cachedModel, processor: cachedProcessor };
    }
    if (modelPromise) {
        return modelPromise;
    }

    modelPromise = (async () => {
        postProgress(5, 'Loading AI engine...', 'First-time setup — saved in browser');

        const progressMap = new Map();
        const modelLoad = AutoModel.from_pretrained('briaai/RMBG-1.4', {
            config: { model_type: 'custom' },
            device: 'wasm',
            dtype: 'q8',
            progress_callback: (info) => {
                if (!info) return;
                if (info.status === 'progress' && typeof info.progress === 'number') {
                    progressMap.set(info.file || 'model', info.progress);
                    const vals = Array.from(progressMap.values());
                    const avgPct = Math.max(1, Math.min(100, Math.round(vals.reduce((a, b) => a + b, 0) / Math.max(1, vals.length))));
                    if (avgPct >= 99) {
                        postProgress(null, 'Preparing AI model...', 'Almost done — optimizing in background');
                    } else {
                        postProgress(avgPct, 'Downloading AI model...', 'First-time setup — saved in browser');
                    }
                } else if (info.status === 'done' || info.status === 'ready') {
                    postProgress(null, 'Preparing AI model...', 'Almost done — optimizing in background');
                }
            },
        });

        const processorLoad = AutoProcessor.from_pretrained('briaai/RMBG-1.4', {
            config: {
                do_normalize: true,
                do_pad: false,
                do_rescale: true,
                do_resize: true,
                image_mean: [0.5, 0.5, 0.5],
                feature_extractor_type: 'ImageFeatureExtractor',
                image_std: [1, 1, 1],
                resample: 2,
                rescale_factor: 0.00392156862745098,
                size: { width: 640, height: 640 },
            },
        });

        const [model, processor] = await Promise.all([modelLoad, processorLoad]);
        cachedModel = model;
        cachedProcessor = processor;
        return { model, processor };
    })().catch((err) => {
        modelPromise = null;
        cachedModel = null;
        cachedProcessor = null;
        throw err;
    });

    return modelPromise;
}

self.addEventListener('message', async (event) => {
    const msg = event.data || {};
    const { type, id } = msg;

    if (type === 'preload') {
        try {
            await ensureModelReady();
            self.postMessage({ type: 'ready', id });
        } catch (err) {
            self.postMessage({
                type: 'error',
                id,
                message: err?.message || 'Background model preload failed.',
            });
        }
        return;
    }

    if (type === 'remove_bg') {
        try {
            const { model, processor } = await ensureModelReady();
            const width = Number(msg.width || 0);
            const height = Number(msg.height || 0);
            const rgba = new Uint8ClampedArray(msg.buffer);

            postProgress(null, 'Analyzing portrait...', 'Removing background cleanly');
            const rawImg = new RawImage(rgba, width, height, 4);
            const { pixel_values } = await processor(rawImg);

            postProgress(null, 'Processing portrait mask...', 'Finishing edges');
            const { output } = await model({ input: pixel_values });

            const maskTensor = output[0].mul(255).to('uint8');
            const dims = maskTensor.dims || [];
            const maskH = Number(dims[dims.length - 2] || height);
            const maskW = Number(dims[dims.length - 1] || width);
            const rawData = maskTensor.data;
            const maskBytes = new Uint8Array(rawData.length);
            maskBytes.set(rawData);

            self.postMessage(
                {
                    type: 'result',
                    id,
                    width: maskW,
                    height: maskH,
                    buffer: maskBytes.buffer,
                },
                [maskBytes.buffer]
            );
        } catch (err) {
            self.postMessage({
                type: 'error',
                id,
                message: err?.message || 'Background removal failed in worker.',
            });
        }
    }
});
