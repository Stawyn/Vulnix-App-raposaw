import './bootstrap';
import '../css/app.css';
import Chart from 'chart.js/auto'; // <--- ADICIONE ESTA LINHA
window.Chart = Chart; // Torna o Chart global para o seu script no Blade