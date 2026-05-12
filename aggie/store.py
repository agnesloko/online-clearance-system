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

# Define which students will have store items (only 5 students total)
STORE_STUDENTS = [
    'G126/005/2022',   # Computer Science
    'G127/008/2022',   # BIT
    'EDS/010/2022',    # Education Science
    'EDA/015/2022',    # Education Arts
    'G126/020/2022'    # Computer Science
]

# Store items available
STORE_ITEMS = [
    {'name': 'Lab Coat', 'code': 'LAB001', 'value': 1500},
    {'name': 'Safety Goggles', 'code': 'SAF001', 'value': 800},
    {'name': 'Calculator', 'code': 'CAL001', 'value': 1200},
    {'name': 'Drawing Set', 'code': 'DRW001', 'value': 2500},
    {'name': 'USB Flash Drive', 'code': 'USB001', 'value': 1000},
    {'name': 'Notebook Pack', 'code': 'NTB001', 'value': 500},
    {'name': 'Pen Set', 'code': 'PEN001', 'value': 300},
    {'name': 'Backpack', 'code': 'BAG001', 'value': 2000},
    {'name': 'Water Bottle', 'code': 'WTR001', 'value': 400},
    {'name': 'ID Card Holder', 'code': 'IDC001', 'value': 200}
]

def create_store_items(connection):
    """Insert store items into database"""
    cursor = connection.cursor()
    
    # Disable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 0")
    
    # Clear existing data
    cursor.execute("TRUNCATE TABLE store_borrowings")
    cursor.execute("TRUNCATE TABLE store_items")
    
    # Re-enable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 1")
    
    # Insert items
    for item in STORE_ITEMS:
        cursor.execute("""
            INSERT INTO store_items (item_name, item_code, item_value)
            VALUES (%s, %s, %s)
        """, (item['name'], item['code'], item['value']))
    
    connection.commit()
    print(f"Inserted {len(STORE_ITEMS)} store items")
    cursor.close()

def assign_store_items(connection):
    """Assign store items to selected students"""
    cursor = connection.cursor()
    
    # Get all items
    cursor.execute("SELECT id, item_name, item_code, item_value FROM store_items")
    items = cursor.fetchall()
    
    total_borrowings = 0
    
    print(f"\nAssigning items to {len(STORE_STUDENTS)} students...")
    
    for reg_number in STORE_STUDENTS:
        # Assign 1-3 items per student
        num_items = random.randint(1, 3)
        assigned_items = random.sample(items, num_items)
        
        for item in assigned_items:
            # Random borrowing date (between 1 month and 6 months ago)
            days_ago = random.randint(30, 180)
            borrowed_date = datetime.now() - timedelta(days=days_ago)
            
            # Due date (2 weeks after borrowing)
            due_days = random.randint(14, 21)
            due_date = borrowed_date + timedelta(days=due_days)
            
            # Determine if returned (80% return rate)
            returned = random.random() < 0.8
            returned_date = None
            status = 'borrowed'
            fine_amount = 0
            
            if returned:
                # Returned within reasonable time
                return_days = random.randint(1, due_days + 14)
                returned_date = borrowed_date + timedelta(days=return_days)
                status = 'returned'
                
                # Calculate fine if returned late
                if returned_date > due_date:
                    days_overdue = (returned_date - due_date).days
                    fine_amount = days_overdue * 10  # KES 10 per day
                    status = 'overdue'
            else:
                # Not returned - calculate fine
                days_overdue = (datetime.now() - due_date).days
                if days_overdue > 0:
                    fine_amount = days_overdue * 10
                    status = 'overdue'
            
            cursor.execute("""
                INSERT INTO store_borrowings 
                (reg_number, item_id, item_name, item_code, borrowed_date, due_date, returned_date, status, fine_amount)
                VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
            """, (
                reg_number, item[0], item[1], item[2],
                borrowed_date.date(), due_date.date(),
                returned_date.date() if returned_date else None,
                status, fine_amount
            ))
            total_borrowings += 1
    
    connection.commit()
    print(f"Assigned {total_borrowings} store items to {len(STORE_STUDENTS)} students")
    cursor.close()

def update_finance_table(connection):
    """Update finance_table with store fines"""
    cursor = connection.cursor()
    
    # Check if store_fine column exists, if not add it
    try:
        cursor.execute("SHOW COLUMNS FROM finance_table LIKE 'store_fine'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE finance_table ADD COLUMN store_fine DECIMAL(10,2) DEFAULT 0")
    except:
        pass
    
    # Reset store_fine for all students to 0
    cursor.execute("UPDATE finance_table SET store_fine = 0")
    
    # Get all students with unpaid store fines
    cursor.execute("""
        SELECT sb.reg_number, SUM(sb.fine_amount) as total_fine
        FROM store_borrowings sb
        WHERE sb.status = 'overdue' AND sb.fine_amount > 0
        GROUP BY sb.reg_number
    """)
    students_with_fines = cursor.fetchall()
    
    # Update finance_table
    for reg_number, total_fine in students_with_fines:
        cursor.execute("""
            UPDATE finance_table 
            SET store_fine = %s
            WHERE reg_number = %s
        """, (total_fine, reg_number))
    
    connection.commit()
    print(f"Updated store fines for {len(students_with_fines)} students in finance_table")
    cursor.close()

def main():
    try:
        # Connect to database
        print("Connecting to database...")
        connection = mysql.connector.connect(**db_config)
        print("Connected successfully!")
        
        # Create store items
        print("\n" + "="*50)
        print("CREATING STORE ITEMS")
        print("="*50)
        create_store_items(connection)
        
        # Assign store items to students
        print("\n" + "="*50)
        print("ASSIGNING STORE ITEMS TO STUDENTS")
        print("="*50)
        assign_store_items(connection)
        
        # Update finance table with fines
        print("\n" + "="*50)
        print("UPDATING FINANCE TABLE WITH STORE FINES")
        print("="*50)
        update_finance_table(connection)
        
        # Summary
        print("\n" + "="*50)
        print("FINAL SUMMARY")
        print("="*50)
        
        cursor = connection.cursor()
        
        # Count students with store items
        cursor.execute("SELECT COUNT(DISTINCT reg_number) FROM store_borrowings")
        store_students = cursor.fetchone()[0]
        
        # Count students with fines
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM store_borrowings 
            WHERE status = 'overdue' AND fine_amount > 0
        """)
        students_with_fines = cursor.fetchone()[0]
        
        # Total fines
        cursor.execute("""
            SELECT SUM(fine_amount) FROM store_borrowings 
            WHERE status = 'overdue'
        """)
        total_fines = cursor.fetchone()[0] or 0
        
        print(f"\nStore Statistics:")
        print(f"  - Total students: 100")
        print(f"  - Students with store items: {store_students}")
        print(f"  - Students with overdue items/fines: {students_with_fines}")
        print(f"  - Total store fines: KES {total_fines:,.2f}")
        
        print("\nStudents with store items:")
        cursor.execute("""
            SELECT DISTINCT sb.reg_number, s.first_name, s.last_name, s.course
            FROM store_borrowings sb
            JOIN students s ON sb.reg_number = s.reg_number
            ORDER BY s.course, sb.reg_number
        """)
        students = cursor.fetchall()
        for student in students:
            print(f"  {student[0]} | {student[1]} {student[2]} | {student[3]}")
        
        print("\nSample Store Borrowings:")
        cursor.execute("""
            SELECT reg_number, item_name, status, fine_amount 
            FROM store_borrowings 
            LIMIT 10
        """)
        samples = cursor.fetchall()
        for sample in samples:
            status_text = "Returned" if sample[2] == 'returned' else "Overdue" if sample[2] == 'overdue' else "Borrowed"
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