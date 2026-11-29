<style>
    #acc-panel { position: fixed; top: 20px; right: 20px; z-index: 9999; font-family: Arial, sans-serif; }
    #acc-toggle-btn { background: #004085; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; font-size: 16px; box-shadow: 0 2px 5px rgba(0,0,0,0.3); }
    #acc-content { display: none; background: white; padding: 15px; border: 1px solid #ccc; border-radius: 5px; margin-top: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.2); }
    .acc-btn { display: block; width: 100%; margin-bottom: 5px; padding: 8px; cursor: pointer; border: 1px solid #ccc; background: #f8f9fa; color: #333; text-align: left; }
    .acc-btn:hover { background: #e2e6ea; }
    .acc-active { border: 2px solid #004085 !important; font-weight: bold; }
    
    body.high-contrast { background-color: #000 !important; color: #fff !important; }
    body.high-contrast * { border: 2px solid #fff !important; outline: 2px solid #fff !important; background-color: #000 !important; color: #fff !important; box-shadow: none !important; }
    body.high-contrast a, body.high-contrast button, body.high-contrast .acc-btn { color: #004085 !important; border-color: #004085 !important; }
    body.high-contrast img { filter: grayscale(100%) contrast(120%); }
    body.high-contrast #acc-panel, body.high-contrast #acc-content { border: 2px solid #fff !important; }
</style>

<div id="acc-panel">
    <button id="acc-toggle-btn">♿ Доступность</button>
    
    <div id="acc-content">
        <div style="margin-bottom: 10px; font-weight: bold; color: #333;">Размер шрифта:</div>
        <button class="acc-btn font-size-btn" data-size="100%">100%</button>
        <button class="acc-btn font-size-btn" data-size="125%">125%</button>
        <button class="acc-btn font-size-btn" data-size="150%">150%</button>
        
        <div style="margin-top: 15px; margin-bottom: 10px; font-weight: bold; color: #333;">Режим:</div>
        <button class="acc-btn" id="contrast-btn">Черно-белый режим</button>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggleBtn = document.getElementById('acc-toggle-btn');
        const content = document.getElementById('acc-content');
        const fontBtns = document.querySelectorAll('.font-size-btn');
        const contrastBtn = document.getElementById('contrast-btn');

        toggleBtn.addEventListener('click', function() {
            content.style.display = content.style.display === 'none' ? 'block' : 'none';
        });

        const savedSize = localStorage.getItem('acc-font-size');
        if (savedSize) {
            document.documentElement.style.fontSize = savedSize;
            updateActiveFontBtn(savedSize);
        }

        fontBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                const size = this.getAttribute('data-size');
                document.documentElement.style.fontSize = size;
                localStorage.setItem('acc-font-size', size);
                updateActiveFontBtn(size);
            });
        });

        function updateActiveFontBtn(size) {
            fontBtns.forEach(b => b.classList.remove('acc-active'));
            document.querySelector(`.font-size-btn[data-size="${size}"]`).classList.add('acc-active');
        }

        const savedContrast = localStorage.getItem('acc-contrast');
        if (savedContrast === 'true') {
            document.body.classList.add('high-contrast');
            contrastBtn.classList.add('acc-active');
        }

        contrastBtn.addEventListener('click', function() {
            document.body.classList.toggle('high-contrast');
            const isHigh = document.body.classList.contains('high-contrast');
            localStorage.setItem('acc-contrast', isHigh);
            
            if(isHigh) {
                contrastBtn.classList.add('acc-active');
            } else {
                contrastBtn.classList.remove('acc-active');
            }
        });
    });
</script>