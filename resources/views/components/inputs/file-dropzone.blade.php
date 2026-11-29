@props([
    'name' => 'files',
    'label' => 'Upload brochures, menus, price lists, or photos',
])

<div
    x-data="{
        items: [],
        clientError: '',
        dragging: false,
        maxBytes: 10 * 1024 * 1024,
        maxFiles: 10,
        allowedTypes: ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
        allowedExts: ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        handleSelect(event) {
            this.addFiles(event.target.files);
        },
        handleDrop(event) {
            this.dragging = false;
            this.addFiles(event.dataTransfer.files);
        },
        addFiles(fileList) {
            this.clientError = '';
            const incoming = Array.from(fileList || []);
            for (const file of incoming) {
                if (this.items.length >= this.maxFiles) {
                    this.clientError = 'Maximum 10 files can be uploaded at once.';
                    break;
                }
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                const validType = this.allowedTypes.includes(file.type) || this.allowedExts.includes(ext);
                if (!validType) {
                    this.clientError = `${file.name}: unsupported format. Use PDF, JPG, PNG, or WEBP.`;
                    continue;
                }
                if (file.size > this.maxBytes) {
                    this.clientError = `${file.name}: exceeds the 10 MB limit.`;
                    continue;
                }
                const duplicate = this.items.some((it) => it.file.name === file.name && it.file.size === file.size);
                if (duplicate) continue;

                const isImage = file.type.startsWith('image/') || ['jpg', 'jpeg', 'png', 'webp'].includes(ext);
                const preview = isImage ? URL.createObjectURL(file) : null;
                this.items.push({
                    id: `${file.name}-${file.size}-${Date.now()}-${Math.random()}`,
                    file,
                    ext: ext.toUpperCase() || 'FILE',
                    isImage,
                    preview,
                    sizeLabel: this.formatBytes(file.size),
                });
            }
            this.syncInput();
        },
        removeItem(id) {
            const idx = this.items.findIndex((i) => i.id === id);
            if (idx === -1) return;
            if (this.items[idx].preview) URL.revokeObjectURL(this.items[idx].preview);
            this.items.splice(idx, 1);
            this.syncInput();
        },
        syncInput() {
            const dt = new DataTransfer();
            for (const item of this.items) dt.items.add(item.file);
            this.$refs.fileInput.files = dt.files;
        },
        formatBytes(bytes) {
            if (bytes < 1024) return `${bytes} B`;
            if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
            return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
        }
    }"
    class="flex flex-col gap-2"
>
    <label for="intake-files" class="text-[13px] font-semibold text-[#1E1B4B]">{{ $label }}</label>
    <p id="intake-files-hint" class="text-[13px] font-semibold text-[#6B6A8F]">PDF, JPG, PNG, or WEBP · Up to 10 MB each (max 10 files).</p>

    <div
        @dragover.prevent="dragging = true"
        @dragleave.prevent="dragging = false"
        @drop.prevent="handleDrop($event)"
        :class="dragging ? 'border-[#4338F0] bg-[#D7F55C]/25 ring-4 ring-[#D7F55C]/60' : 'border-[#9B5CF6]/35 bg-[#F5F5FF]/70 hover:border-[#4338F0] hover:bg-[#F5F5FF]'"
        class="relative flex flex-col items-center justify-center rounded-[20px] border-2 border-dashed px-6 py-7 text-center transition"
    >
        <input
            x-ref="fileInput"
            id="intake-files"
            name="{{ $name }}[]"
            type="file"
            multiple
            accept=".pdf,image/jpeg,image/png,image/webp"
            aria-describedby="intake-files-hint"
            @change="handleSelect($event)"
            class="sr-only"
        >

        <div class="mb-2 flex h-12 w-12 items-center justify-center rounded-2xl bg-[#D7F55C] text-[#1E1B4B] shadow-sm">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4" />
                <polyline points="17 8 12 3 7 8" />
                <line x1="12" y1="3" x2="12" y2="15" />
            </svg>
        </div>

        <p class="text-sm font-semibold text-[#1E1B4B]">
            Drag &amp; drop files here, or
            <button
                type="button"
                @click="$refs.fileInput.click()"
                class="text-[#4338F0] underline underline-offset-2 hover:text-[#322AC0] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4338F0]"
            >
                browse your device
            </button>
        </p>
        <p class="mt-1 text-[13px] font-semibold text-[#6B6A8F]">Menu photos, price lists, brochures, or storefront images</p>
    </div>

    <div x-show="clientError" x-cloak role="alert" class="rounded-2xl border border-[#E11D48]/30 bg-rose-50 px-3.5 py-2 text-[13px] font-semibold text-[#E11D48]" x-text="clientError"></div>

    @if ($errors->has('files') || $errors->has('files.*'))
        <div role="alert" class="rounded-2xl border border-[#E11D48]/30 bg-rose-50 px-3.5 py-2 text-[13px] font-semibold text-[#E11D48]">
            {{ $errors->first('files') ?: $errors->first('files.*') }}
        </div>
    @endif

    <ul x-show="items.length > 0" x-cloak class="mt-1 grid gap-2 sm:grid-cols-2">
        <template x-for="item in items" :key="item.id">
            <li class="flex items-center justify-between gap-3 rounded-2xl border border-[#9B5CF6]/25 bg-white p-2.5 shadow-sm">
                <div class="flex min-w-0 items-center gap-3">
                    <template x-if="item.isImage">
                        <img :src="item.preview" :alt="item.file.name" class="h-11 w-11 shrink-0 rounded-xl border border-[#9B5CF6]/20 object-cover">
                    </template>
                    <template x-if="!item.isImage">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#D7F55C] text-xs font-bold text-[#1E1B4B]" x-text="item.ext"></div>
                    </template>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-[#1E1B4B]" x-text="item.file.name"></p>
                        <p class="text-[13px] font-semibold text-[#6B6A8F]">
                            <span class="inline-block rounded-full bg-[#F5F5FF] px-2 py-0.5 text-[11px] font-bold text-[#4338F0]" x-text="item.ext"></span>
                            <span class="ml-1" x-text="item.sizeLabel"></span>
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="removeItem(item.id)"
                    title="Remove file"
                    class="min-h-[36px] shrink-0 rounded-full px-2.5 py-1 text-[13px] font-semibold text-[#E11D48] hover:bg-rose-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#E11D48]"
                >
                    Remove
                </button>
            </li>
        </template>
    </ul>
</div>
