const arm = document.querySelector(".spiderman");
const web = document.getElementById("web");
const goblin = document.getElementById("goblin");
const impact = document.getElementById("impact");
const spiderman = document.querySelector(".spiderman");
const gameOn = document.getElementById("gameOn");

spiderman.addEventListener("click", () => {
    gameOn.classList.remove("show");
    void gameOn.offsetWidth;
    gameOn.classList.add("show");
});

document.body.addEventListener("click", () => {
    arm.classList.remove("swing");
    void arm.offsetWidth;
    arm.classList.add("swing");

    const spiderX = 165;
    const gobRect = goblin.getBoundingClientRect();
    const scene = document.querySelector(".scene").getBoundingClientRect();
    
    // Calculate the distance to exactly reach the goblin
    const gobX = gobRect.left - scene.left + 40; 
    const length = gobX - spiderX;

    // 1. Shoot Web Outward
    web.style.transition = "width 0.3s ease-out";
    web.style.width = length + "px";

    // 2. Impact and Pull Back
    setTimeout(() => {
        // Flash Effect
        impact.style.left = (gobX - 15) + "px";
        impact.style.bottom = "165px";
        impact.classList.remove("flash");
        void impact.offsetWidth;
        impact.classList.add("flash");

        // Goblin's head swaps to the "oh noo" photo + speech bubble
        goblin.classList.remove("hit");
        void goblin.offsetWidth;
        goblin.classList.add("hit");

        // Spider-Man's head swaps to his surprised-reaction photo too
        spiderman.classList.remove("hit");
        void spiderman.offsetWidth;
        spiderman.classList.add("hit");

        // Calculate how far to pull the Goblin towards Spider-Man
        // We pull him negative X so he moves left alongside the retracting web
        const pullDistance = -(length - 30); 

        // Goblin gets yanked — slow 4s pull back to Spider-Man
        goblin.style.transition = "transform 4s ease-in";
        goblin.style.transform = `translateX(${pullDistance}px) rotate(-15deg)`;

        // Web retracts identically to the pull speed
        web.style.transition = "width 4s ease-in";
        web.style.width = "30px"; 

    }, 300); // Trigger slightly before full extension for a "snap" feel

    // 3. Reset positions (after the 4s pull-back finishes)
    setTimeout(() => {
        web.style.transition = "none";
        web.style.width = "0px";
        
        goblin.style.transition = "transform 0s";
        goblin.style.transform = "translateX(0px) rotate(-4deg)";
        goblin.classList.remove("hit");
        spiderman.classList.remove("hit");
    }, 4400); 
});