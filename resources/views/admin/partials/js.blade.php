    <!-- Core JS -->
    <!-- build:js assets/vendor/js/core.js -->
    <script src="{{ asset('assets/vendor/libs/jquery/jquery.js') }}"></script>
    <script src="{{ asset('assets/vendor/libs/popper/popper.js') }}"></script>
    <script src="{{ asset('assets/vendor/js/bootstrap.js') }}"></script>
    <script src="{{ asset('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js') }}"></script>

    <script src="{{ asset('assets/vendor/js/menu.js') }}"></script>
    <!-- endbuild -->

    <!-- Main JS -->
    <script src="{{ asset('assets/js/main.js') }}"></script>

    <!-- Page JS -->
    <script src="{{ asset('assets/js/dashboards-analytics.js') }}"></script>

    <!-- Place this tag in your head or just before your close body tag. -->
    <script async defer src="https://buttons.github.io/buttons.js"></script>

    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Dropify JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/js/dropify.min.js"></script>

    <script src="https://cdn.datatables.net/2.2.1/js/dataTables.js"></script>

    <!-- JS Select2 -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script src="{{ asset('tinymce/tinymce.min.js') }}"></script>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script src="https://unpkg.com/boxicons@2.1.4/dist/boxicons.js"></script>

    <script>
        window.encodeBase64Utf8 = function(str) {
            const bytes = new TextEncoder().encode(str || '');
            let binary = '';
            for (let i = 0; i < bytes.length; i++) {
                binary += String.fromCharCode(bytes[i]);
            }
            return btoa(binary);
        };

        window.uint8ToBase64Url = function(bytes) {
            let binary = '';
            for (let i = 0; i < bytes.length; i++) {
                binary += String.fromCharCode(bytes[i]);
            }
            return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
        };

        window.uploadFileInChunks = async function(file, onProgress, customFilename) {
            const CHUNK_SIZE = 36 * 1024; // 36 KB raw -> ~48 KB Base64URL ASCII murni (aman dari ModSecurity)
            const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
            const uploadId = 'up_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 12);
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '{{ csrf_token() }}';
            const uploadUrl = "{{ route('admin.upload-chunk', [], false) }}";
            let lastResult = null;

            for (let chunkIndex = 0; chunkIndex < totalChunks; chunkIndex++) {
                const start = chunkIndex * CHUNK_SIZE;
                const end = Math.min(start + CHUNK_SIZE, file.size);
                const buffer = await file.slice(start, end).arrayBuffer();
                const chunkData = window.uint8ToBase64Url(new Uint8Array(buffer));

                const params = new URLSearchParams();
                params.append('_token', csrfToken);
                params.append('upload_id', uploadId);
                params.append('chunk_index', String(chunkIndex));
                params.append('total_chunks', String(totalChunks));
                params.append('chunk_data', chunkData);

                let response;
                try {
                    response = await fetch(uploadUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                        },
                        body: params.toString()
                    });
                } catch (netErr) {
                    throw new Error('Koneksi terputus di chunk ' + (chunkIndex + 1) + '/' + totalChunks + ': ' + (netErr && netErr.message ? netErr.message : 'NetworkError'));
                }

                let json = null;
                try {
                    json = await response.json();
                } catch (err) {
                    throw new Error('Respon server tidak valid di chunk ' + (chunkIndex + 1) + '/' + totalChunks + ' (HTTP ' + response.status + ')');
                }

                if (!response.ok) {
                    throw new Error((json && json.message) ? json.message : ('Upload gagal di chunk ' + (chunkIndex + 1) + '/' + totalChunks + ' (HTTP ' + response.status + ')'));
                }

                lastResult = json;

                if (typeof onProgress === 'function') {
                    onProgress(Math.round(((chunkIndex + 1) / totalChunks) * 100));
                }
            }

            if (!lastResult || !lastResult.done || !lastResult.path) {
                throw new Error('Upload gambar tidak selesai dengan benar.');
            }

            return lastResult;
        };

        window.submitFormWithChunkedUploads = async function(formEl, options) {
            const $form = $(formEl);
            const $submitBtn = $form.find('button[type="submit"]');
            const originalBtnHtml = $submitBtn.html();
            const allowedTypes = ['image/png', 'image/jpeg', 'image/jpg'];
            const maxSize = 2 * 1024 * 1024;

            const thumbInput = options.thumbnailInputSelector ? formEl.querySelector(options.thumbnailInputSelector) : null;
            const thumbFile = thumbInput && thumbInput.files && thumbInput.files[0] ? thumbInput.files[0] : null;

            const multiInputs = options.multiFileSelector ? Array.from(formEl.querySelectorAll(options.multiFileSelector)) : [];
            const multiFiles = [];

            for (const input of multiInputs) {
                if (input.files && input.files.length > 0) {
                    for (const f of Array.from(input.files)) {
                        if (f.size > maxSize) {
                            Swal.fire({ title: 'Ukuran Terlalu Besar', text: 'Ukuran foto konten maksimal 2MB (' + f.name + ').', icon: 'error' });
                            return;
                        }
                        if (f.type && !allowedTypes.includes(f.type)) {
                            Swal.fire({ title: 'Format Tidak Didukung', text: 'Foto konten harus PNG, JPG, atau JPEG (' + f.name + ').', icon: 'error' });
                            return;
                        }
                        multiFiles.push(f);
                    }
                }
            }

            const totalFiles = (thumbFile ? 1 : 0) + multiFiles.length;
            let currentFileNum = 0;

            $submitBtn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin"></i> Menyimpan...');

            try {
                // Hapus hidden input lama dari percobaan sebelumnya jika ada
                if (options.multiHiddenName) {
                    $form.find('input[type="hidden"][name="' + options.multiHiddenName + '"]').remove();
                }
                if (options.thumbnailHiddenSelector) {
                    $(options.thumbnailHiddenSelector).val('');
                }

                if (thumbFile && options.thumbnailHiddenSelector) {
                    currentFileNum++;
                    const res = await window.uploadFileInChunks(thumbFile, function(pct) {
                        $submitBtn.html('<i class="bx bx-loader-alt bx-spin"></i> Mengupload gambar ' + currentFileNum + '/' + totalFiles + ' (' + pct + '%)...');
                    });
                    $(options.thumbnailHiddenSelector).val(res.path);
                }

                if (multiFiles.length > 0 && options.multiHiddenName) {
                    for (const file of multiFiles) {
                        currentFileNum++;
                        const res = await window.uploadFileInChunks(file, function(pct) {
                            $submitBtn.html('<i class="bx bx-loader-alt bx-spin"></i> Mengupload gambar ' + currentFileNum + '/' + totalFiles + ' (' + pct + '%)...');
                        });
                        $('<input>').attr({
                            type: 'hidden',
                            name: options.multiHiddenName,
                            value: res.path
                        }).appendTo($form);
                    }
                }

                // Encode konten TinyMCE ke Base64
                if (options.contentEditorId && options.contentHiddenSelector) {
                    const editor = typeof tinymce !== 'undefined' ? tinymce.get(options.contentEditorId) : null;
                    const rawHtml = editor ? editor.getContent() : ($('#' + options.contentEditorId).val() || '');
                    $(options.contentHiddenSelector).val(window.encodeBase64Utf8(rawHtml));
                }

                // Disable input file asli agar file biner besar tidak ikut terkirim di POST akhir
                if (thumbInput && thumbFile) {
                    thumbInput.disabled = true;
                }
                multiInputs.forEach(function(input) {
                    if (input.files && input.files.length > 0) {
                        input.disabled = true;
                    }
                });

                $submitBtn.html('<i class="bx bx-loader-alt bx-spin"></i> Menyimpan data...');
                formEl.submit();
            } catch (err) {
                $submitBtn.prop('disabled', false).html(originalBtnHtml);
                Swal.fire({
                    title: 'Upload Gagal',
                    text: err && err.message ? err.message : 'Terjadi kesalahan saat mengupload gambar.',
                    icon: 'error'
                });
            }
        };
    </script>

@push('after-script')

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const selects = document.querySelectorAll('.select2');
            selects.forEach(select => $(select).select2());
        });

        $(document).ready(function() {
            $('.datatable').each(function() {
                if (!$.fn.DataTable.isDataTable(this)) {
                    new DataTable(this, {
                        // ordering: false
                        // pageLength: 300
                    });
                }
            });
        });

        $(document).ready(function() {
            $('.dropify').dropify();
        });

        function confirmDelete(event) {
            event.preventDefault(); // Mencegah form mengirimkan data sebelum konfirmasi

            // Menampilkan SweetAlert konfirmasi
            Swal.fire({
                title: 'Apakah Anda yakin?',
                text: "Data yang dihapus tidak dapat dipulihkan!",
                icon: 'warning',
                showCancelButton: true,
                cancelButtonColor: "#3085d6",
                confirmButtonColor: "#d33",
                confirmButtonText: 'Ya, hapus!',
                cancelButtonText: 'Batal',
            }).then((result) => {
                if (result.isConfirmed) {
                    // Jika konfirmasi diterima, kirimkan form untuk menghapus
                    event.target.closest('form').submit();
                }
            });
        }
        document.addEventListener('DOMContentLoaded', function () {
            tinymce.init({
                selector: '.tinymce',
                license_key: 'gpl',
                base_url: '/tinymce',
                suffix: '.min',

                height: 450,
                relative_urls: false,
                remove_script_host: false,
                plugins: 'image link lists table code',
                toolbar: `
                    undo redo |
                    bold italic |
                    alignleft aligncenter alignright |
                    bullist numlist |
                    image link table |
                    code
                `,

                images_upload_url: "{{ route('admin.upload-image', [], false) }}",
                images_upload_credentials: true,

                // Gunakan chunked upload agar aman dari limit ModSecurity
                images_upload_handler: function(blobInfo, progress) {
                    return window.uploadFileInChunks(blobInfo.blob(), progress, blobInfo.filename())
                        .then(function(res) {
                            if (!res || typeof res.location !== 'string') {
                                throw new Error('URL gambar tidak valid.');
                            }
                            return res.location;
                        });
                }
            });
        });
    </script>

    @if (session('success'))
        <script>
            Swal.fire({
                title: 'Success!',
                text: '{{ session('success') }}',
                icon: 'success',
                confirmButtonText: 'OK'
            });
        </script>
    @endif

    @if (session('error'))
        <script>
            Swal.fire({
                title: 'Error!',
                text: '{{ session('error') }}',
                icon: 'error',
                confirmButtonText: 'OK'
            });
        </script>
    @endif
@endpush