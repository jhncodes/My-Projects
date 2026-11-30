import java.util.*;

// Abstract base class for all characters
abstract class Character {
    protected String name;  // Name of the character
    protected int health;   // Current health of the character
    private final int maxHealth; // Maximum health for tracking full health

    public Character(String name, int health) {
        this.name = name;
        this.health = health;
        this.maxHealth = health;
    }

    // Abstract method to display stats, implemented by subclasses
    public abstract void displayStats();

    // Check if the character is still alive
    public boolean isAlive() {
        return health > 0;
    }

    // Display health using emoji hearts (❤️ for full, 🖤 for empty)
    public void displayHealth() {
        int fullHearts = health / 10;                  // Number of full hearts
        int emptyHearts = maxHealth / 10 - fullHearts; // Number of empty hearts
        String hearts = "❤️".repeat(fullHearts) + "🖤".repeat(emptyHearts);
        System.out.println(name + " Health: " + hearts);
    }

    // Apply damage to the character
    public void takeDamage(int damage) {
        health -= damage;
        if (health < 0) health = 0; // Prevent health from going below 0
        System.out.println(name + " takes " + damage + " damage!");
        displayHealth(); // Display health only once
    }
}

// ===================== Hero Class ===================== //
class Hero extends Character {
    private List<Skill> skills;  // List of available skills
    private int atk;             // Base attack power
    private int agility;         // Speed/agility stat
    private int criticalHit;     // Critical hit chance (%)

    public Hero(String name, int health, List<Skill> skills, int atk, int agility, int criticalHit) {
        super(name, health);
        this.skills = skills;
        this.atk = atk;
        this.agility = agility;
        this.criticalHit = criticalHit;
    }

    // Display hero's stats
    @Override
    public void displayStats() {
        System.out.println(name + " | Health: " + health + " | ATK: " + atk + " | Agility: " + agility + " | Critical Hit: " + criticalHit + "%");
        System.out.println("Skills:");
        for (int i = 0; i < skills.size(); i++) {
            System.out.println((i + 1) + ". " + skills.get(i));
        }
    }

    // Allow the player to choose a skill
    public Skill chooseSkill() {
        Scanner scanner = new Scanner(System.in);
        System.out.println("Choose a skill for this encounter:");
        for (int i = 0; i < skills.size(); i++) {
            System.out.println((i + 1) + ". " + skills.get(i));
        }

        // Loop until a valid skill is chosen
        while (true) {
            try {
                int choice = Integer.parseInt(scanner.nextLine()) - 1;
                if (choice >= 0 && choice < skills.size()) {
                    return skills.get(choice);
                } else {
                    System.out.println("Invalid choice. Try again.");
                }
            } catch (NumberFormatException e) {
                System.out.println("Invalid input. Please enter a number.");
            }
        }
    }

    // Hero attacks the enemy using the selected skill
    public void attack(Enemy enemy, Skill skill) {
        System.out.println(name + " uses " + skill.getName() + "!");
        System.out.println("⚔️ --- " + skill.getName() + " --- ⚔️");
        int damage = atk + skill.getPower(); // Calculate total damage
        enemy.takeDamage(damage);
    }
}

// ===================== Enemy Class ===================== //
class Enemy extends Character {
    private int atk;             // Attack power
    private int agility;         // Speed/agility stat
    private int criticalHit;     // Critical hit chance (%)

    public Enemy(String name, int health, int atk, int agility, int criticalHit) {
        super(name, health);
        this.atk = atk;
        this.agility = agility;
        this.criticalHit = criticalHit;
    }

    // Display enemy's stats
    @Override
    public void displayStats() {
        System.out.println(name + " | Health: " + health + " | ATK: " + atk + " | Agility: " + agility + " | Critical Hit: " + criticalHit + "%");
        System.out.println("   [👹]");
        System.out.println("  /| |\\ -- A fearsome foe awaits!");
    }

    // Enemy attacks the hero
    public void attack(Hero hero) {
        System.out.println(name + " strikes!");
        System.out.println("💀 --- Savage Attack --- 💀");
        int damage = atk + (int) (Math.random() * 5); // Add randomness to attack
        hero.takeDamage(damage);
    }
}

// ===================== Skill Class ===================== //
class Skill {
    private String name;  // Skill name
    private int power;    // Skill power value

    public Skill(String name, int power) {
        this.name = name;
        this.power = power;
    }

    // Getter for skill name
    public String getName() {
        return name;
    }

    // Getter for skill power
    public int getPower() {
        return power;
    }

    // Override toString for better skill display
    @Override
    public String toString() {
        return name + " (Power: " + power + ")";
    }
}
