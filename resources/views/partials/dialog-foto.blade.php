{{-- Popup untuk memperbesar foto pemeriksaan. Cukup di-include satu kali per halaman. --}}
<dialog id="dialog-foto" class="lebar" onclick="if (event.target === this) this.close()">
    <div class="modal-head"><h3>Foto Pemeriksaan</h3></div>
    <div class="modal-body">
        <img id="dialog-foto-img" class="foto-besar" src="" alt="Foto pemeriksaan">
    </div>
    <div class="modal-foot">
        <form method="dialog"><button class="btn">Tutup</button></form>
    </div>
</dialog>
<script>
    function bukaFoto(url) {
        document.getElementById('dialog-foto-img').src = url;
        document.getElementById('dialog-foto').showModal();
    }
</script>