</main>
  </div>
</div>

<script>
function updateClock() {
  const now = new Date();
  const el = document.getElementById('liveClock');
  if (el) {
    el.textContent = now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' }) + ' • ' + now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
  }
}
updateClock();
setInterval(updateClock, 15000);
</script>

<?php if (!empty($_SESSION['flash'])): ?>
<script>
  Swal.fire({
    toast: true, position: 'top-end',
    icon: '<?= e($_SESSION['flash']['type']) ?>',
    title: '<?= e($_SESSION['flash']['msg']) ?>',
    showConfirmButton: false, timer: 3000, timerProgressBar: true
  });
</script>
<?php unset($_SESSION['flash']); endif; ?>

</body>
</html>