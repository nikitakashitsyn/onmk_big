<style>
    #custom-lightbox {
        display: none;
        position: fixed;
        top: 0; left: 0; width: 100vw; height: 100vh;
        background: rgba(0, 0, 0, 0.85);
        z-index: 99999;
        overflow: hidden;
    }
    
    #custom-lightbox .lb-image-container {
        width: 100%; height: 100%;
        display: flex; justify-content: center; align-items: center;
        overflow: auto;
    }
    
    #custom-lightbox img {
        max-width: 95%; max-height: 95%;
        transition: transform 0.2s ease-in-out;
        transform-origin: center center;
        border-radius: 4px;
    }
    
    #custom-lightbox .lb-controls {
        position: absolute;
        bottom: 30px; left: 50%;
        transform: translateX(-50%);
        background: rgba(255, 255, 255, 0.95);
        padding: 10px 20px;
        border-radius: 10px;
        display: flex; gap: 15px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
    }
    
    #custom-lightbox .lb-btn {
        font-size: 20px; font-weight: bold;
        padding: 10px 20px; cursor: pointer;
        border: 1px solid #ccc; border-radius: 5px;
        background: #f8f9fa; color: #333;
        transition: all 0.2s;
    }
    
    #custom-lightbox .lb-btn:hover {
        background: #e2e6ea;
    }

    #custom-lightbox .lb-btn-close {
        position: absolute;
        top: 20px; right: 20px;
        width: 64px; height: 64px;
        font-size: 40px; line-height: 60px;
        text-align: center;
        background: #d9534f; color: white;
        border: none; border-radius: 50%;
        cursor: pointer; z-index: 100000;
        box-shadow: 0 4px 10px rgba(0,0,0,0.5);
    }

    #custom-lightbox .lb-btn-close:hover {
        background: #c9302c;
    }
</style>

<div id="custom-lightbox">
    <button class="lb-btn-close" onclick="closeCustomLightbox()">×</button>
    
    <div class="lb-image-container">
        <img id="custom-lb-img" src="" alt="Увеличенное изображение">
    </div>
    
    <div class="lb-controls">
        <button class="lb-btn" onclick="zoomCustomLightbox(0.25)">+</button>
        <button class="lb-btn" onclick="resetCustomLightbox()">Сброс</button>
        <button class="lb-btn" onclick="zoomCustomLightbox(-0.25)">-</button>
    </div>
</div>

<script>
    let lbCurrentScale = 1;
    let lbImageElement = document.getElementById('custom-lb-img');

    document.addEventListener('click', function(e) {
        if (e.target && e.target.classList.contains('zoomable-image')) {
            document.getElementById('custom-lightbox').style.display = 'block';
            lbImageElement.src = e.target.src;
            lbCurrentScale = 1;
            lbImageElement.style.transform = `scale(${lbCurrentScale})`;
        }
    });

    function closeCustomLightbox() {
        document.getElementById('custom-lightbox').style.display = 'none';
        lbImageElement.src = '';
    }

    function zoomCustomLightbox(step) {
        lbCurrentScale += step;
        if (lbCurrentScale < 0.5) lbCurrentScale = 0.5;
        if (lbCurrentScale > 3) lbCurrentScale = 3;
        lbImageElement.style.transform = `scale(${lbCurrentScale})`;
    }

    function resetCustomLightbox() {
        lbCurrentScale = 1;
        lbImageElement.style.transform = `scale(${lbCurrentScale})`;
    }
</script>