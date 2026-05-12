import random
import mysql.connector
from datetime import datetime, timedelta

# Database connection configuration
db_config = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'clearance'
}

# Define which students will have sports assignments (5 per course)
SPORTS_STUDENTS = {
    'CS': ['G126/001/2022', 'G126/005/2022', 'G126/010/2022', 'G126/015/2022', 'G126/020/2022'],
    'BIT': ['G127/002/2022', 'G127/007/2022', 'G127/012/2022', 'G127/017/2022', 'G127/022/2022'],
    'EDS': ['EDS/001/2022', 'EDS/006/2022', 'EDS/011/2022', 'EDS/016/2022', 'EDS/021/2022'],
    'EDA': ['EDA/003/2022', 'EDA/008/2022', 'EDA/013/2022', 'EDA/018/2022', 'EDA/023/2022']
}

# Sports items available
SPORTS_ITEMS = [
    {'name': 'Football Jersey', 'category': 'Apparel', 'value': 2500},
    {'name': 'Football Boots', 'category': 'Footwear', 'value': 4500},
    {'name': 'Basketball Jersey', 'category': 'Apparel', 'value': 2800},
    {'name': 'Basketball Shoes', 'category': 'Footwear', 'value': 5500},
    {'name': 'Rugby Boots', 'category': 'Footwear', 'value': 6000},
    {'name': 'Track Suit', 'category': 'Apparel', 'value': 3500},
    {'name': 'Swimming Goggles', 'category': 'Equipment', 'value': 1200},
    {'name': 'Swim Cap', 'category': 'Equipment', 'value': 500},
    {'name': 'Tennis Racket', 'category': 'Equipment', 'value': 4500},
    {'name': 'Cricket Bat', 'category': 'Equipment', 'value': 3800},
    {'name': 'Hockey Stick', 'category': 'Equipment', 'value': 3200},
    {'name': 'Athletics Vest', 'category': 'Apparel', 'value': 1800},
    {'name': 'Volleyball', 'category': 'Ball', 'value': 2200},
    {'name': 'Netball', 'category': 'Ball', 'value': 2100},
    {'name': 'Gym Bag', 'category': 'Accessory', 'value': 1500}
]

def create_sports_items(connection):
    """Insert sports items into database"""
    cursor = connection.cursor()
    
    # Disable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 0")
    
    # Clear existing items and assignments
    cursor.execute("TRUNCATE TABLE sports_assignments")
    cursor.execute("TRUNCATE TABLE sports_items")
    
    # Re-enable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 1")
    
    # Insert items
    for item in SPORTS_ITEMS:
        cursor.execute("""
            INSERT INTO sports_items (item_name, item_category, item_value)
            VALUES (%s, %s, %s)
        """, (item['name'], item['category'], item['value']))
    
    connection.commit()
    print(f"Inserted {len(SPORTS_ITEMS)} sports items")
    cursor.close()

def assign_sports_items(connection):
    """Assign sports items to selected students"""
    cursor = connection.cursor()
    
    # Get all items
    cursor.execute("SELECT id, item_name, item_value FROM sports_items")
    items = cursor.fetchall()
    
    total_assignments = 0
    
    for course, students in SPORTS_STUDENTS.items():
        print(f"\nAssigning items for {course} students...")
        
        for reg_number in students:
            # Assign 1-3 items per student
            num_items = random.randint(1, 3)
            assigned_items = random.sample(items, num_items)
            
            for item in assigned_items:
                # Random assignment date (between 6 months and 2 years ago)
                days_ago = random.randint(180, 730)
                assigned_date = datetime.now() - timedelta(days=days_ago)
                
                # Due date (2-4 months after assignment)
                due_days = random.randint(60, 120)
                due_date = assigned_date + timedelta(days=due_days)
                
                # Determine if returned (70% returned, 30% still have)
                returned = random.random() < 0.7
                returned_date = None
                status = 'assigned'
                fine_amount = 0
                
                if returned:
                    # Returned within reasonable time
                    return_days = random.randint(1, due_days + 30)
                    returned_date = assigned_date + timedelta(days=return_days)
                    status = 'returned'
                    
                    # Calculate fine if returned late
                    if returned_date > due_date:
                        days_overdue = (returned_date - due_date).days
                        fine_amount = days_overdue * 50
                        status = 'overdue'
                else:
                    # Not returned - calculate fine
                    days_overdue = (datetime.now() - due_date).days
                    if days_overdue > 0:
                        fine_amount = days_overdue * 50
                        status = 'overdue'
                
                cursor.execute("""
                    INSERT INTO sports_assignments 
                    (reg_number, item_id, item_name, assigned_date, due_date, returned_date, status, fine_amount)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s)
                """, (
                    reg_number, item[0], item[1], 
                    assigned_date.date(), due_date.date(), 
                    returned_date.date() if returned_date else None,
                    status, fine_amount
                ))
                total_assignments += 1
    
    connection.commit()
    print(f"\nAssigned {total_assignments} sports items to students")
    cursor.close()

def update_finance_table(connection):
    """Update finance_table with sports fines"""
    cursor = connection.cursor()
    
    # First reset sports_fine for all students to 0
    cursor.execute("UPDATE finance_table SET sports_fine = 0")
    
    # Get all students with unpaid sports fines
    cursor.execute("""
        SELECT sa.reg_number, SUM(sa.fine_amount) as total_fine
        FROM sports_assignments sa
        WHERE sa.status = 'overdue' AND sa.fine_amount > 0
        GROUP BY sa.reg_number
    """)
    students_with_fines = cursor.fetchall()
    
    # Update finance_table
    for reg_number, total_fine in students_with_fines:
        cursor.execute("""
            UPDATE finance_table 
            SET sports_fine = %s
            WHERE reg_number = %s
        """, (total_fine, reg_number))
    
    connection.commit()
    print(f"Updated sports fines for {len(students_with_fines)} students in finance_table")
    cursor.close()

def main():
    try:
        # Connect to database
        print("Connecting to database...")
        connection = mysql.connector.connect(**db_config)
        print("Connected successfully!")
        
        # Create sports items
        print("\n" + "="*50)
        print("CREATING SPORTS ITEMS")
        print("="*50)
        create_sports_items(connection)
        
        # Assign sports items to students
        print("\n" + "="*50)
        print("ASSIGNING SPORTS ITEMS TO STUDENTS")
        print("="*50)
        assign_sports_items(connection)
        
        # Update finance table with fines
        print("\n" + "="*50)
        print("UPDATING FINANCE TABLE WITH SPORTS FINES")
        print("="*50)
        update_finance_table(connection)
        
        # Summary
        print("\n" + "="*50)
        print("FINAL SUMMARY")
        print("="*50)
        
        cursor = connection.cursor()
        
        # Count students with sports items
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM sports_assignments
        """)
        sports_students = cursor.fetchone()[0]
        
        # Count students with fines
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM sports_assignments 
            WHERE status = 'overdue' AND fine_amount > 0
        """)
        students_with_fines = cursor.fetchone()[0]
        
        # Total fines
        cursor.execute("""
            SELECT SUM(fine_amount) FROM sports_assignments 
            WHERE status = 'overdue'
        """)
        total_fines = cursor.fetchone()[0] or 0
        
        print(f"\nSports Statistics:")
        print(f"  - Students with sports assignments: {sports_students}")
        print(f"  - Students with overdue items/fines: {students_with_fines}")
        print(f"  - Total sports fines: KES {total_fines:,.2f}")
        
        print("\nStudents with sports assignments per course:")
        for course, students in SPORTS_STUDENTS.items():
            print(f"  {course}: {len(students)} students")
            for reg in students:
                cursor.execute("""
                    SELECT COUNT(*), SUM(fine_amount) 
                    FROM sports_assignments 
                    WHERE reg_number = %s AND status = 'overdue'
                """, (reg,))
                count, fines = cursor.fetchone()
                if count and count > 0:
                    print(f"    - {reg}: {count} overdue item(s), Fine: KES {fines:,.2f}")
                else:
                    print(f"    - {reg}: All items returned")
        
        # Show sample of items per student
        print("\nSample Sports Assignments:")
        cursor.execute("""
            SELECT reg_number, item_name, status, fine_amount 
            FROM sports_assignments 
            LIMIT 15
        """)
        samples = cursor.fetchall()
        for sample in samples:
            status_text = "Returned" if sample[2] == 'returned' else "Overdue" if sample[2] == 'overdue' else "Assigned"
            print(f"  {sample[0]} | {sample[1]} | {status_text} | Fine: KES {sample[3]:,.2f}")
        
        cursor.close()
        
    except mysql.connector.Error as err:
        print(f"Database Error: {err}")
    except Exception as e:
        print(f"Error: {e}")
    finally:
        if 'connection' in locals() and connection.is_connected():
            connection.close()
            print("\nDatabase connection closed.")

if __name__ == "__main__":
    main()