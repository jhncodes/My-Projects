import java.util.Arrays;
import java.util.Random;
import java.util.Scanner;

public class Main {
    private static Scanner scanner = new Scanner(System.in);
    private static Random random = new Random();

    public static void main(String[] args) {
        while (true) {
            displayWelcomeMessage();
            String gamerId = getAdventurerID();
            Hero hero = chooseHero();

            System.out.println("\nYou have chosen " + hero.name + "!");
            hero.displayStats();
            System.out.println("\nYour journey begins now!");

            // Main Adventure Loop
            boolean isHeroAlive = adventure(hero);

            // Game Outcome
            if (isHeroAlive) {
                finalBossBattle(hero, gamerId);
            }

            // Replay Option
            if (!playAgain()) {
                System.out.println("\nThank you for playing 'The Shards of Astralis'! Farewell, adventurer!");
                break;
            }
            System.out.println("\nRestarting the game...\n");
        }
    }

    // Displays the game's welcome message and storyline
    private static void displayWelcomeMessage() {
        System.out.println("====== Welcome to 'The Shards of Astralis' ======\n");
        System.out.println("Storyline:");
        System.out.println("The world of Astralis is on the brink of chaos. The Nexus Shards, mystical stones of immense power, have been shattered.");
        System.out.println("You, a mighty hero, must collect the shards from the clutches of powerful guardians and restore balance to the world.\n");
    }

    // Prompts the player to enter their Adventurer ID
    private static String getAdventurerID() {
        System.out.print("Enter your Adventurer ID: ");
        String gamerId = scanner.nextLine();
        System.out.println("\nLoading.......");
        pause(2);
        System.out.println("\nWelcome, fearless adventurer " + gamerId + "!\n");
        return gamerId;
    }

    // Allows the player to choose their hero
    private static Hero chooseHero() {
        System.out.println("Hero Selection:");
        System.out.println("A. Kael - The Blazing Swordsman");
        System.out.println("   ,==:==,");
        System.out.println("   |🔥🔥🔥|");
        System.out.println("   | 🔥🔥 | -- Master of flames!");
        System.out.println("B. Selene - The Shadow Huntress");
        System.out.println("   (^.^)");
        System.out.println("  <|=|=> -- Silent but deadly.");
        System.out.println("C. Auron - The Arcane Guardian");
        System.out.println("   @@@@@@");
        System.out.println("  (✨✨✨✨) -- Wielder of arcane power.");
        System.out.print("\nPlease select your Hero: ");

        while (true) {
            String choice = scanner.nextLine().trim().toUpperCase();
            switch (choice) {
                case "A":
                    System.out.println("🔥 You chose Kael, the Blazing Swordsman!");
                    return new Hero("Kael", 100,
                            Arrays.asList(new Skill("Inferno Slash", 5), new Skill("Blazing Strike", 10), new Skill("Molten Fury", 15)),
                            10, 8, 7);
                case "B":
                    System.out.println("🌑 You chose Selene, the Shadow Huntress!");
                    return new Hero("Selene", 100,
                            Arrays.asList(new Skill("Shadow Strike", 6), new Skill("Phantom Dagger", 10), new Skill("Silent Fury", 25)),
                            11, 10, 10);
                case "C":
                    System.out.println("✨ You chose Auron, the Arcane Guardian!");
                    return new Hero("Auron", 100,
                            Arrays.asList(new Skill("Mana Surge", 6), new Skill("Ethereal Blast", 10), new Skill("Mystic Barrier", 15)),
                            15, 6, 7);
                default:
                    System.out.print("Invalid choice. Please select A, B, or C: ");
            }
        }
    }

    // Adventure: series of battles with enemies
    private static boolean adventure(Hero hero) {
        String[] enemyNames = {"Frost Giant", "Spectral Knight", "Venomous Hydra"};
        for (int i = 1; i <= 3; i++) {
            if (!hero.isAlive()) return false;

            Enemy enemy = generateEnemy(enemyNames[random.nextInt(enemyNames.length)]);
            System.out.println("\nEncounter " + i + ":");
            enemy.displayStats();

            // Battle loop
            while (hero.isAlive() && enemy.isAlive()) {
                enemy.displayHealth();
                Skill selectedSkill = hero.chooseSkill();
                hero.attack(enemy, selectedSkill);
                if (enemy.isAlive()) {
                    enemy.attack(hero);
                }
            }

            if (!hero.isAlive()) {
                System.out.println("\n" + hero.name + " has fallen. The quest ends here. Game Over!");
                return false;
            } else {
                System.out.println("\n" + enemy.name + " has been vanquished!");
            }
        }
        return true;
    }

    // Final boss battle
    private static void finalBossBattle(Hero hero, String gamerId) {
        System.out.println("\nThe final step of your journey takes you to the Nexus Chamber...");
        pause(2);
        System.out.println("Awaiting you is the ancient Warden of the Nexus, Lord Malakar!");
        Enemy boss = new Enemy("Lord Malakar", 70, 15, 12, 15);
        boss.displayStats();

        // Boss battle loop
        while (hero.isAlive() && boss.isAlive()) {
            boss.displayHealth();
            Skill selectedSkill = hero.chooseSkill();
            hero.attack(boss, selectedSkill);
            if (boss.isAlive()) {
                boss.attack(hero);
            }
        }

        if (hero.isAlive()) {
            System.out.println("\nCongratulations, " + gamerId + "! You have restored the Nexus Shards and saved Astralis!");
        } else {
            System.out.println("\nGame Over, " + gamerId + ". The Nexus remains shattered. Better luck next time!");
        }
    }

    // Generates a random enemy
    private static Enemy generateEnemy(String name) {
        int health = random.nextInt(20) + 30;
        int atk = random.nextInt(5) + 5;
        int agility = random.nextInt(5) + 5;
        int criticalHit = random.nextInt(5) + 3;
        return new Enemy(name, health, atk, agility, criticalHit);
    }

    // Pauses the game for a given number of seconds
    private static void pause(int seconds) {
        try {
            Thread.sleep(seconds * 1000);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
        }
    }

    // Prompts the player to play again
    private static boolean playAgain() {
        System.out.print("\nWould you like to play again? (yes/no): ");
        String choice = scanner.nextLine().trim().toLowerCase();
        return choice.equals("yes");
    }
}
