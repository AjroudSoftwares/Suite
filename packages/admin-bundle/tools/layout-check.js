// Added to every page by tests/App/public/index.php when ADMIN_LAYOUT_CHECK is set (tools/screenshots.php). Writes what
// it finds in <html data-layout-problems>: a page wider than the window, things outside it, text too pale to read.
addEventListener('load', () => setTimeout(() => {
    const theme = new URLSearchParams(location.search).get('_theme');
    const style = document.createElement('style');
    style.textContent = '*, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }';
    document.head.append(style);
    if (theme) document.documentElement.dataset.bsTheme = theme;

    const root = document.documentElement;
    const problems = [];
    const name = (element) => element.tagName.toLowerCase() + (element.id ? '#' + element.id : '') + [...element.classList].slice(0, 3).map((c) => '.' + c).join('');
    const visible = (element) => element.checkVisibility({visibilityProperty: true, opacityProperty: true}) && !element.closest('.visually-hidden, .visually-hidden-focusable, [inert]');
    if (root.scrollWidth > root.clientWidth) problems.push(`the page is ${root.scrollWidth - root.clientWidth}px wider than the window`);

    const scrolls = (element) => {
        for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            if (getComputedStyle(parent).overflowX !== 'visible' || getComputedStyle(parent).position === 'fixed') return true;
        }
        return false;
    };
    // A 1x1 canvas turns any CSS color into red, green, blue and opacity.
    const context = Object.assign(document.createElement('canvas'), {width: 1, height: 1}).getContext('2d', {willReadFrequently: true});
    const rgba = (color) => {
        context.clearRect(0, 0, 1, 1);
        context.fillStyle = color;
        context.fillRect(0, 0, 1, 1);
        const [r, g, b, a] = context.getImageData(0, 0, 1, 1).data;
        return [r, g, b, a / 255];
    };
    const over = (top, bottom) => [0, 1, 2].map((i) => top[i] * top[3] + bottom[i] * (1 - top[3])).concat(1);
    const luminance = (color) => {
        const [r, g, b] = color.slice(0, 3).map((v) => (v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const background = (element) => {
        const layers = [];
        for (let node = element; node; node = node.parentElement) {
            const computed = getComputedStyle(node);
            if (computed.backgroundImage !== 'none') return null; // an image or a gradient: for people to judge
            layers.push(rgba(computed.backgroundColor));
            if (layers.at(-1)[3] === 1) break;
        }
        return layers.reverse().reduce((under, layer) => over(layer, under), [255, 255, 255, 1]);
    };

    const seen = new Set();
    for (const element of document.body.querySelectorAll('*')) {
        if (element.closest('svg') || !visible(element)) continue;
        const box = element.getBoundingClientRect();
        if (box.width > 0 && (box.left < -1 || box.right > root.clientWidth + 1) && getComputedStyle(element).position !== 'fixed' && !scrolls(element)) {
            problems.push(`${name(element)} is outside the window`);
        }
        const text = [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '');
        if (!text || element.closest(':disabled, [aria-disabled="true"], .disabled')) continue;
        const under = background(element);
        if (!under) continue;
        const computed = getComputedStyle(element);
        const [a, b] = [luminance(over(rgba(computed.color), under)), luminance(under)];
        const contrast = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
        const size = parseFloat(computed.fontSize);
        const needed = size >= 24 || (size >= 18.66 && Number(computed.fontWeight) >= 700) ? 3 : 4.5;
        const message = `${name(element)} has a contrast of ${contrast.toFixed(2)}, ${needed} is needed`;
        if (contrast < needed - 0.01 && !seen.has(message)) {
            seen.add(message);
            problems.push(message);
        }
    }
    root.dataset.layoutProblems = JSON.stringify(problems);
}, 300));
